<?php
namespace App\Services\Dashboard;

use App\Enums\UserTypeEnum;
use App\Models\User;
use App\Services\Dashboard\Concerns\ManagesAccounts;
use App\Traits\HasImage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class TraineeService
{
    use HasImage, ManagesAccounts;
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


        return $user;

    }

    /** Trainee accounts only. */
    protected function accounts(): Builder
    {
        return $this->user->newQuery()->trainees();
    }
}
