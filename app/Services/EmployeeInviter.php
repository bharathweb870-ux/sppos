<?php

namespace App\Services;

use App\Models\BranchUserAccess;
use App\Models\Business;
use App\Models\BusinessMembership;
use App\Models\Employee;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Adds a person to a business workspace as an employee:
 * user account (when new), membership, role, branch access and employee row.
 */
class EmployeeInviter
{
    /**
     * @param  array{name: string, email: string, role_id: int, branch_id: int, password?: string|null}  $data
     * @return array{0: Employee, 1: bool} [employee, isNewUser]
     */
    public function invite(Business $business, User $actor, array $data): array
    {
        $existingUser = User::query()->where('email', $data['email'])->first();
        $isNewUser = $existingUser === null;
        $password = $data['password'] ?? null;

        $employee = DB::transaction(function () use ($data, $business, $actor, $existingUser, $isNewUser, $password) {
            if ($isNewUser) {
                $user = User::query()->create([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'password' => $password ? Hash::make($password) : Str::random(48),
                ]);
                // The invitation is sent to this address, so it counts as verified.
                $user->forceFill(['email_verified_at' => now()])->save();
            } else {
                $user = $existingUser;
            }

            $membership = new BusinessMembership([
                'user_id' => $user->id,
                'status' => 'active',
                'invited_by' => $actor->id,
                'joined_at' => now(),
            ]);
            $membership->business_id = $business->id;
            $membership->save();

            $userRole = new UserRole(['user_id' => $user->id, 'role_id' => $data['role_id']]);
            $userRole->business_id = $business->id;
            $userRole->save();

            $access = new BranchUserAccess(['user_id' => $user->id, 'branch_id' => $data['branch_id']]);
            $access->business_id = $business->id;
            $access->save();

            $employee = new Employee([
                'user_id' => $user->id,
                'branch_id' => $data['branch_id'],
                'employee_code' => $this->nextEmployeeCode($business),
                'status' => 'active',
            ]);
            $employee->business_id = $business->id;
            $employee->save();

            return $employee;
        });

        if ($isNewUser && empty($password)) {
            Password::sendResetLink(['email' => $data['email']]);
        }

        return [$employee, $isNewUser];
    }

    public function nextEmployeeCode(Business $business): string
    {
        $number = Employee::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)
            ->count() + 1;

        do {
            $code = 'EMP-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
            $exists = Employee::query()->withoutGlobalScope('business')
                ->where('business_id', $business->id)
                ->where('employee_code', $code)
                ->exists();
            $number++;
        } while ($exists);

        return $code;
    }
}
