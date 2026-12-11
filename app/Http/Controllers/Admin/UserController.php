<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Users\CreateUser;
use App\Actions\Users\UpdateUser;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UserFormRequest;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pengelolaan akun tabel `user` oleh Admin (registrasi publik dimatikan).
 * Peran ditentukan oleh baris permission yang dipilih (permission.Type).
 */
class UserController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', User::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'in:'.implode(',', [...array_column(UserRole::cases(), 'value'), 'none'])],
        ]);

        $role = $filters['role'] ?? null;

        $users = User::query()
            ->with('permissionRecord')
            ->when($filters['q'] ?? null, function (Builder $query, string $term): void {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $query->where(fn (Builder $query) => $query->where('SW', 'like', $like)->when(ctype_digit($term), fn (Builder $query) => $query->orWhere('ID', (int) $term)));
            })
            ->when($role === 'none', fn (Builder $query) => $query->whereDoesntHave('permissionRecord', fn (Builder $permission) => $permission->granting()))
            ->when($role !== null && $role !== 'none', fn (Builder $query) => $query->withRole(UserRole::from((string) $role)))
            ->orderBy('SW')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (User $user): array => [
                'id' => $user->ID,
                'username' => $user->SW,
                'permission' => $user->permissionRecord !== null
                    ? $user->permissionRecord->ID.' — '.$user->permissionRecord->Module.' ('.$user->permissionRecord->Type.')'
                    : '#'.$user->Permission.' (tidak ditemukan)',
                'role' => $user->role()?->value,
                'role_label' => $user->role()?->label() ?? 'Tanpa akses',
            ]);

        return Inertia::render('admin/users/Index', [
            'users' => $users,
            'filters' => ['q' => $filters['q'] ?? '', 'role' => $role ?? ''],
            'roles' => [
                ...array_map(fn (UserRole $role): array => ['value' => $role->value, 'label' => $role->label()], UserRole::cases()),
                ['value' => 'none', 'label' => 'Tanpa akses'],
            ],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', User::class);

        return Inertia::render('admin/users/Form', [
            'account' => null,
            ...$this->formOptions(),
        ]);
    }

    public function store(UserFormRequest $request, CreateUser $action): RedirectResponse
    {
        /** @var array{user_id?: int|null, username: string, password: string, permission_id: int} $data */
        $data = $request->validated();
        $user = $action->handle($request->user(), $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Akun {$user->SW} (ID {$user->ID}) dibuat."]);

        return to_route('admin.users.index');
    }

    public function edit(User $user): Response
    {
        Gate::authorize('update', $user);

        return Inertia::render('admin/users/Form', [
            'account' => [
                'id' => $user->ID,
                'username' => $user->SW,
                'permission_id' => $user->Permission,
            ],
            ...$this->formOptions(),
        ]);
    }

    public function update(UserFormRequest $request, User $user, UpdateUser $action): RedirectResponse
    {
        /** @var array{password?: string|null, permission_id: int} $data */
        $data = $request->validated();
        $action->handle($request->user(), $user, $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Akun {$user->SW} diperbarui."]);

        return to_route('admin.users.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'permissions' => Permission::query()->orderBy('ID')->get()
                ->map(fn (Permission $permission): array => [
                    'value' => $permission->ID,
                    'label' => $permission->ID.' — '.$permission->Module.' ('.$permission->Type.') → '
                        .($permission->role()?->label() ?? 'tanpa akses SalesPO'),
                ])->values()->all(),
            'nextId' => User::nextId(),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'passwordMax' => (int) config('salespo.password.max', 20),
        ];
    }
}
