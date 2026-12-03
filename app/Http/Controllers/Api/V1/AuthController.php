<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\User;
use App\Models\WorkScheduleDay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'device_name' => ['sometimes', 'string', 'max:255'],
            'staff_id' => ['nullable', 'string', 'max:255', 'unique:users,staff_id'],
            'position' => ['nullable', 'string', 'max:255'],
            'group' => ['nullable', 'string', 'max:255'],
        ]);

        $user = User::query()->create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'staff_id' => $validated['staff_id'] ?? null,
            'position' => $validated['position'] ?? null,
            'group' => $validated['group'] ?? null,
        ]);

        return response()->json([
            'data' => [
                'user' => $user,
                'token' => $user->createApiToken($validated['device_name'] ?? 'api'),
            ],
        ], Response::HTTP_CREATED);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['sometimes', 'string', 'max:255'],
        ]);

        $user = User::query()
            ->where('email', $validated['email'])
            ->first();

        if ($user === null || ! Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => 'The provided credentials are incorrect.',
            ]);
        }

        return response()->json([
            'data' => [
                'user' => $user,
                'token' => $user->createApiToken($validated['device_name'] ?? 'api'),
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $request->user(),
        ]);
    }

    /**
     * Permanently delete the signed-in account and everything it owns.
     *
     * The Khmer Calendar app calls this from Profile → Delete account, which Google Play
     * requires for apps that let people create an account. The rows are deleted one table
     * at a time instead of relying only on the foreign keys' ON DELETE rules, because some
     * MySQL-compatible databases do not enforce foreign keys.
     */
    public function destroy(Request $request): Response
    {
        $user = $request->user();

        DB::transaction(function () use ($user): void {
            $cycleIds = $user->workScheduleCycles()->pluck('id');
            $templateIds = $user->workShiftTemplates()->pluck('id');

            // Work days: the user's own and any inside the user's cycles (ON DELETE CASCADE).
            WorkScheduleDay::query()
                ->where('user_id', $user->id)
                ->orWhereIn('work_schedule_cycle_id', $cycleIds)
                ->delete();

            // Other people's roster days that use one of this user's shift templates stay,
            // without the shift (ON DELETE SET NULL).
            WorkScheduleDay::query()
                ->whereIn('work_shift_template_id', $templateIds)
                ->update(['work_shift_template_id' => null]);

            $user->workScheduleCycles()->delete();
            $user->workShiftTemplates()->delete();
            $user->workScheduleSettings()->delete();
            $user->holidayEvents()->delete();
            $user->events()->delete();
            $user->notes()->delete();

            // Entries the user created go; entries someone else assigned to them stay, unassigned.
            $user->ownedScheduleEntries()->delete();
            $user->assignedScheduleEntries()->update(['assignee_id' => null]);

            $user->apiTokens()->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();

            $user->delete();
        });

        return response()->noContent();
    }

    public function logout(Request $request): Response
    {
        $currentToken = $request->user()->getRelation('currentApiToken');

        if ($currentToken instanceof ApiToken) {
            $currentToken->delete();

            return response()->noContent();
        }

        $plainToken = $request->bearerToken();

        if ($plainToken !== null && $plainToken !== '') {
            ApiToken::query()
                ->where('user_id', $request->user()->id)
                ->where('token_hash', hash('sha256', $plainToken))
                ->delete();
        }

        return response()->noContent();
    }
}
