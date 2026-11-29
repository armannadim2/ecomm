<?php

namespace App\Filament\Resources\Newsletters\Pages;

use App\Domain\Marketing\Actions\SendNewsletter;
use App\Domain\Marketing\Models\Newsletter;
use App\Domain\Marketing\Models\NewsletterSubscriber;
use App\Domain\Shared\Exceptions\DomainRuleException;
use App\Filament\Resources\Newsletters\NewsletterResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditNewsletter extends EditRecord
{
    protected static string $resource = NewsletterResource::class;

    protected function getHeaderActions(): array
    {
        /** @var Newsletter $newsletter */
        $newsletter = $this->getRecord();

        return [
            Action::make('sendTest')
                ->label('Enviarme una prueba')
                ->icon('heroicon-o-paper-airplane')
                ->color('gray')
                ->schema([TextInput::make('email')->label('Correo')->email()->required()->default(fn () => auth()->user()?->email)])
                ->action(function (array $data, SendNewsletter $send) use ($newsletter) {
                    $send->sendTest($newsletter->refresh(), $data['email']);
                    Notification::make()->success()->title('Prueba enviada a '.$data['email'])->send();
                }),
            Action::make('send')
                ->label('Enviar a los suscriptores')
                ->icon('heroicon-o-megaphone')
                ->color('success')
                ->visible(fn () => ! $newsletter->isSent() && auth()->user()->can('newsletter.send'))
                ->requiresConfirmation()
                ->modalHeading('Enviar el boletín')
                ->modalDescription(fn () => 'Se enviará a '.NewsletterSubscriber::query()->active()->count().' suscriptores confirmados. No se puede deshacer ni volver a enviar.')
                ->action(function (SendNewsletter $send) use ($newsletter) {
                    try {
                        $count = $send->handle($newsletter);
                    } catch (DomainRuleException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();

                        return;
                    }
                    Notification::make()->success()->title("Boletín enviado a {$count} suscriptores")->send();
                    $this->redirect(NewsletterResource::getUrl('index'));
                }),
            DeleteAction::make(),
        ];
    }
}
