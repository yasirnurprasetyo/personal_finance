<?php

namespace App\Policies;

use App\Policies\Concerns\AuthorizesWorkspaceMasterData;

class PaymentMethodPolicy
{
    use AuthorizesWorkspaceMasterData;
}
