<?php

namespace App\Domain\Marketing\Policies;

use App\Domain\Marketing\Models\Newsletter;
use App\Domain\Shared\Policies\PermissionPolicy;
use App\Domain\Staff\Models\Staff;
use Illuminate\Database\Eloquent\Model;

class NewsletterPolicy extends PermissionPolicy
{
    protected function prefix(): string
    {
        return 'newsletter';
    }

    /** A sent edition is history: it cannot be changed. */
    public function update(Staff $staff, Model $model): bool
    {
        return ! ($model instanceof Newsletter && $model->isSent()) && parent::update($staff, $model);
    }

    /** Subscribers are managed by themselves (confirm / unsubscribe): staff only look at the list. */
    public function create(Staff $staff): bool
    {
        return parent::create($staff);
    }
}
