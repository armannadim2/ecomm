<?php

namespace App\Domain\Marketing\Policies;

use App\Domain\Shared\Policies\PermissionPolicy;

class DiscountPolicy extends PermissionPolicy
{
    protected function prefix(): string
    {
        return 'discounts';
    }
}
