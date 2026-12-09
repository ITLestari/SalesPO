<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Users\CreateUser;
use App\Actions\Users\ResetUserTwoFactor;
use App\Actions\Users\UpdateUser;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UserFormRequest;
use App\Models\Erp\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pengelolaan akun oleh Admin (registrasi publik dimatikan).
 */
class UserController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', User::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'in:'.implode(',', array_column(UserRole::cases(), 'value'))],
        ]);

        $users = User::query()
            ->with('employee')
            ->when($filters['q'] ?? null, function (Builder $query, string $term): void {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $query->where(fn (Builder $query) => $query->where('name', 'like', $like)->orWhere('username', 'like', $like));
            })
            ->when($filters['role'] ?? null, fn (Builder $query, string $role) => $query->where('role', $role))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (User $user): array => [
                'ulid' => $user->ulid,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'role' => $user->role->value,
                'role_label' => $user->role->label(),
                'employee' => $user->employee !== null ? $user->employee->SW.' — '.$user->employee->Description : null,
                'is_active' => $user->is_active,
                'two_factor' => $user->hasConfirmedTwoFactor(),
                'last_login_at' => $user->last_login_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/users/Index', [
            'users' => $users,
            'filters' => ['q' => $filters['q'] ?? '', 'role' => $filters['role'] ?? ''],
            'roles' => UserRole::options(),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', User::class);

        return Inertia::render('admin/users/Form', [
            'user' => null,
            ...$this->formOptions(),
        ]);
    }

    public function store(UserFormRequest $request, CreateUser $action): RedirectResponse
    {
        /** @var array{name: string, username: string, email?: string|null, password: string, role: string, employee_id?: int|null, is_active?: bool} $data */
        $data = $request->validated();
        $user = $action->handle($request->user(), $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Akun {$user->username} dibuat."]);

        return to_route('admin.users.index');
    }

    public function edit(User $user): Response
    {
        Gate::authorize('update', $user);

        return Inertia::render('admin/users/Form', [
            'user' => [
                'ulid' => $user->ulid,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'role' => $user->role->value,
                'employee_id' => $user->employee_id,
                'is_active' => $user->is_active,
                'two_factor' => $user->hasConfirmedTwoFactor(),
            ],
            ...$this->formOptions(),
        ]);
    }

    public function update(UserFormRequest $request, User $user, UpdateUser $action): RedirectResponse
    {
        /** @var array{name: string, email?: string|null, password?: string|null, role: string, employee_id?: int|null, is_active?: bool} $data */
        $data = $request->validated();
        $action->handle($request->user(), $user, $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Akun {$user->username} diperbarui."]);

        return to_route('admin.users.index');
    }

    public function resetTwoFactor(Request $request, User $user, ResetUserTwoFactor $action): RedirectResponse
    {
        Gate::authorize('resetTwoFactor', $user);

        $action->handle($request->user(), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => "2FA akun {$user->username} direset. Pengguna wajib mendaftar ulang saat login."]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'roles' => UserRole::options(),
            'employees' => Employee::query()->orderBy('SW')->get(['ID', 'SW', 'Description', 'Active'])
                ->map(fn (Employee $employee): array => [
                    'value' => $employee->ID,
                    'label' => $employee->SW.' — '.$employee->Description.($employee->Active === 'Y' ? '' : ' (nonaktif)'),
                ])->values()->all(),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ];
    }
}
