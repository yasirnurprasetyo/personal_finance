<?php

namespace App\Policies;

use App\Policies\Concerns\AuthorizesWorkspaceMasterData;

class CashBankAccountPolicy
{
    use AuthorizesWorkspaceMasterData;
}
