<?php
namespace App\Services\Dashboard;

use App\Enums\UserTypeEnum;
use App\Models\User;
use App\Traits\HasImage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class TraineeService
{
    use HasImage;
    public function __construct(public User $user)
    {}

    public function index()
    {

        return $this->user->trainees()->latest()->paginate(10);
    }



    public function store($data)
    {
        $data['password'] = Hash::make($data['password']);

        if (isset($data['image'])) {
            $data['image'] = $this->saveImage($data['image'], 'user');
        } else {
            $data['image'] = asset('public/default/default.png');
        }
        $data['type'] = UserTypeEnum::TRAINEE->value;
        $data['email_verified_at'] = now();

        $user = $this->user->create($data);

      

        return $user;
    }

    public function show($id)
    {
        return $this->user->findOrFail($id);
    }

    public function update($id, $data)
    {
        $user = $this->user->findOrFail($id);

        $data['password'] = $data['password'] ? Hash::make($data['password']) : $user->password;
        if (isset($data['image'])) {
            $data['image'] = $this->saveImage($data['image'], 'user');
        } else {
            $data['image'] = $user->image;
        }
        $user->update($data);


        return $user;

    }

    public function destroy($id)
    {
        $user = $this->user->findOrFail($id);

        $user->delete();

        return $user;
    }

    public function bulkDelete($ids)
    {
        return $this->user->whereIn('id', $ids)->delete();
    }

}
