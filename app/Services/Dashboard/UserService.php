<?php
namespace App\Services\Dashboard;

use App\Models\User;
use App\Services\Dashboard\Concerns\ManagesAccounts;
use App\Traits\HasImage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class UserService
{
    use HasImage, ManagesAccounts;
    public function __construct(public User $user)
    {}

    public function index()
    {
        return $this->accounts()->with('roles')->latest()->paginate(10);
    }

    public function create()
    {
        return Role::select(['id', 'name'])->get();
    }

    public function store($data)
    {
        $data['password'] = Hash::make($data['password']);

        if (isset($data['image'])) {
            $data['image'] = $this->saveImage($data['image'], 'user');
        } else {
            $data['image'] = asset('public/default/default.png');
        }

        $user = $this->user->create($data);

        if (! empty($data['role_id'])) {
            $user->syncRoles([(int) $data['role_id']]);
        }

        return $user;
    }

    public function show($id)
    {
        return $this->find($id);
    }

    public function update($id, $data)
    {
        $user = $this->find($id);

        $data['password'] = ! empty($data['password']) ? Hash::make($data['password']) : $user->password;
        if (isset($data['image'])) {
            $data['image'] = $this->saveImage($data['image'], 'user');
        } else {
            $data['image'] = $user->image;
        }
        $user->update($data);
        $user->syncRoles(empty($data['role_id']) ? [] : [(int) $data['role_id']]);

        return $user;

    }

    /** Dashboard users (admins and assistants), never the signed-in admin: their own account is edited from the profile page. */
    protected function accounts(): Builder
    {
        return $this->user->newQuery()->whereNull('type')->whereKeyNot(auth()->id());
    }
}
