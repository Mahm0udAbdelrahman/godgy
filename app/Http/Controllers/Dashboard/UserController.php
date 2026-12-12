<?php

namespace App\Http\Controllers\Dashboard;

use App\Traits\HasResourcePermissions;
use Illuminate\Routing\Controllers\HasMiddleware;

use App\Traits\HasImage;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Models\User;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dashboard\User\{StoreUserRequest, UpdateUserRequest};
use App\Services\Dashboard\UserService;

class UserController extends Controller implements HasMiddleware
{
    use HasResourcePermissions;

    public const PERMISSION_PREFIX = 'users';

    public function __construct(public UserService $userService) {}
    use HasImage;
    public function index(Request $request)
    {
        $users = $this->userService->index();
        return view('dashboard.pages.users.index', compact('users'));
    }
    public function create()
    {
        $roles = $this->userService->create();
        return view('dashboard.pages.users.create', compact('roles'));
    }

    public function store(StoreUserRequest $storeUserRequest)
    {

        $data = $storeUserRequest->validated();
        $this->userService->store($data);

        $this->flash(__('User created successfully'));
        return redirect()->route('Admin.users.index');
    }

    public function show($id)
    {
        $user = $this->userService->show($id);
        return view('dashboard.pages.users.show', compact('user'));
    }

    public function edit($id)
    {
        $user  = $this->userService->find($id);
        $roles = $this->userService->create();
        return view('dashboard.pages.users.edit', compact('user', 'roles'));
    }

    public function update($id, UpdateUserRequest $updateUserRequest)
    {

        $data = $updateUserRequest->validated();
        $this->userService->update($id, $data);
        $this->flash(__('User updated successfully'));
        return redirect()->route('Admin.users.index');
    }

    public function destroy(string $id)
    {
        $this->userService->destroy($id);

        $this->flash(__('Deleted successfully'));

        return redirect()->route('Admin.users.index');
    }

    public function bulkDelete(Request $request)
    {
        $data = $request->validate([
            'ids'   => 'required|array',
            'ids.*' => 'integer',
        ]);

        $count = $this->userService->bulkDelete($data['ids']);

        return $this->done(trans_choice(':count account deleted.|:count accounts deleted.', $count, ['count' => $count]));
    }

    /**
     * The signed-in admin's own profile. Open to every admin (no users-* permission needed).
     */
    public function profile(Request $request)
    {
        return view('dashboard.pages.users.profile', ['user' => $request->user()]);
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name'             => ['required', 'string', 'min:2', 'max:120'],
            'email'            => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone'            => ['nullable', 'string', 'max:20', Rule::unique('users', 'phone')->ignore($user->id)],
            'image'            => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
            'current_password' => ['nullable', 'required_with:password', 'current_password'],
            'password'         => ['nullable', 'string', 'min:8', 'confirmed'],
        ]);

        $attributes = [
            'name'  => trim($data['name']),
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
        ];
        if ($request->hasFile('image')) {
            $this->deleteImage($user->image);
            $attributes['image'] = $this->saveImage($request->file('image'), 'user');
        }
        if (! empty($data['password'])) {
            $attributes['password'] = $data['password'];   // hashed by the model cast
        }

        $user->update($attributes);

        $this->flash(__('Profile updated.'));

        return redirect()->route('Admin.profile');
    }
}
