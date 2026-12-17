<?php

namespace App\Actions\Tenancy;

use App\Actions\Access\WorkspaceAccess;
use App\Http\Resources\BankAccountResource;
use App\Models\BankAccount;
use App\Support\EmailText;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

class ManageBankAccounts
{
    use AsAction;

    /**
     * Guests see every account on one small screen and in one email.
     */
    public const MAX = 5;

    /**
     * Guests send their money to these accounts, so only the owner decides where it goes.
     * Staff with settings.view and platform administrators can look at them.
     */
    public function asController(Request $request, ?string $account = null): AnonymousResourceCollection|BankAccountResource|Response
    {
        if ($request->isMethod('get')) {
            return BankAccountResource::collection(BankAccount::query()->orderBy('id')->get());
        }

        return WorkspaceAccess::change($request, 'settings.update', function (WorkspaceAccess $access) use ($request, $account) {
            abort_unless($access->owner(), 403, 'Only the owner can change bank accounts.');
            $model = $account === null ? new BankAccount : BankAccount::query()->where('ulid', $account)->lockForUpdate()->firstOrFail();

            if ($request->isMethod('delete')) {
                WorkspaceAccess::only($request, []);
                $model->delete();
                $access->record('bank_account.deleted', $model, old: $this->state($model));

                return response()->noContent();
            }

            $rules = $this->accountRules($model->exists);
            WorkspaceAccess::only($request, array_keys($rules));
            // People write the number in groups, such as "7710 2238 41".
            if (is_string($number = $request->input('account_number'))) {
                $request->merge(['account_number' => preg_replace('/[\s.-]+/', '', $number)]);
            }
            $data = $request->validate($rules);
            if (! $data) {
                throw ValidationException::withMessages(['bank_account' => ['Provide at least one field.']]);
            }
            // The workspace is locked, so two requests cannot both take the last place.
            abort_if(! $model->exists && BankAccount::query()->count() >= self::MAX, 409, 'A workspace can list at most '.self::MAX.' bank accounts.');

            $old = $model->exists ? $this->state($model) : [];
            $model->fill($data)->save();
            if ($account === null || $model->wasChanged()) {
                $access->record($account === null ? 'bank_account.created' : 'bank_account.updated', $model,
                    ['fields' => array_keys($account === null ? $data : $model->getChanges())], old: $old, new: $this->state($model));
            }

            return new BankAccountResource($model);
        });
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function accountRules(bool $exists): array
    {
        $required = $exists ? ['sometimes', 'required'] : ['required'];

        return [
            'bank_name' => [...$required, 'string', 'max:100', EmailText::NO_WEB_ADDRESS],
            'account_number' => [...$required, 'string', 'digits_between:6,20'],
            'account_holder' => [...$required, 'string', 'max:100', EmailText::NO_WEB_ADDRESS],
        ];
    }

    /**
     * Enough to recognise the account in the log without repeating the full number.
     *
     * @return array{bank_name: string, account_ending: string}
     */
    private function state(BankAccount $account): array
    {
        return ['bank_name' => $account->bank_name, 'account_ending' => substr($account->account_number, -4)];
    }
}
