<?php

namespace App\Domain\Marketing\Models;

use App\Domain\Marketing\Policies\NewsletterPolicy;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** Newsletter subscriber (MKT-04). Editions go only to confirmed, not unsubscribed addresses. */
#[Fillable(['email', 'locale'])]
#[UsePolicy(NewsletterPolicy::class)]
class NewsletterSubscriber extends Model
{
    use HasUlids;

    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    protected function casts(): array
    {
        return [
            'confirmation_sent_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
        ];
    }

    protected function setEmailAttribute(string $value): void
    {
        $this->attributes['email'] = mb_strtolower(trim($value));
    }

    public function isActive(): bool
    {
        return $this->confirmed_at !== null && $this->unsubscribed_at === null;
    }

    /** @param Builder<NewsletterSubscriber> $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNotNull('confirmed_at')->whereNull('unsubscribed_at');
    }

    public function stateLabel(): string
    {
        return match (true) {
            $this->unsubscribed_at !== null => 'Baja',
            $this->confirmed_at !== null => 'Confirmado',
            default => 'Pendiente de confirmar',
        };
    }
}
