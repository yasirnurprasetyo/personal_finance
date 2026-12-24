<?php

namespace App\Providers;

use App\Contracts\AccountingPeriodGuard;
use App\Models\Account;
use App\Models\Asset;
use App\Models\Budget;
use App\Models\CashBankAccount;
use App\Models\Category;
use App\Models\FinancialTransaction;
use App\Models\JournalEntry;
use App\Models\Liability;
use App\Models\PaymentMethod;
use App\Models\RelatedParty;
use App\Models\SavingsGoal;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Policies\AccountPolicy;
use App\Policies\AssetPolicy;
use App\Policies\BudgetPolicy;
use App\Policies\CashBankAccountPolicy;
use App\Policies\CategoryPolicy;
use App\Policies\FinancialTransactionPolicy;
use App\Policies\JournalEntryPolicy;
use App\Policies\LiabilityPolicy;
use App\Policies\PaymentMethodPolicy;
use App\Policies\RelatedPartyPolicy;
use App\Policies\SavingsGoalPolicy;
use App\Policies\WorkspaceMemberPolicy;
use App\Policies\WorkspacePolicy;
use App\Services\AllowAllPeriodGuard;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(AccountingPeriodGuard::class, AllowAllPeriodGuard::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Workspace::class, WorkspacePolicy::class);
        Gate::policy(WorkspaceMember::class, WorkspaceMemberPolicy::class);
        Gate::policy(Account::class, AccountPolicy::class);
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(CashBankAccount::class, CashBankAccountPolicy::class);
        Gate::policy(RelatedParty::class, RelatedPartyPolicy::class);
        Gate::policy(PaymentMethod::class, PaymentMethodPolicy::class);
        Gate::policy(JournalEntry::class, JournalEntryPolicy::class);
        Gate::policy(FinancialTransaction::class, FinancialTransactionPolicy::class);
        Gate::policy(Asset::class, AssetPolicy::class);
        Gate::policy(Liability::class, LiabilityPolicy::class);
        Gate::policy(Budget::class, BudgetPolicy::class);
        Gate::policy(SavingsGoal::class, SavingsGoalPolicy::class);

        RateLimiter::for('login', function (Request $request): Limit {
            $email = Str::transliterate(Str::lower((string) $request->input('email')));

            return Limit::perMinute(5)
                ->by($email.'|'.$request->ip())
                ->response(function (Request $request, array $headers) {
                    return response()->json([
                        'message' => 'Terlalu banyak percobaan login. Silakan coba lagi beberapa saat.',
                    ], 429, $headers);
                });
        });
    }
}
