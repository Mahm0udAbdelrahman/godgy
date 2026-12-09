<?php

namespace App\Http\Controllers\Dashboard;

use App\Traits\HasResourcePermissions;
use Illuminate\Routing\Controllers\HasMiddleware;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Services\Dashboard\SendNotificationService;
use App\Http\Requests\Dashboard\SendNotification\SendNotificationRequest;


class SendNotificationController extends Controller implements HasMiddleware
{
    use HasResourcePermissions;

    public const PERMISSION_PREFIX = 'send_notifications';

    public function __construct(public SendNotificationService $service){}
    public function index()
    {
        $data = $this->service->index();
        return view('dashboard.pages.send_notifications.index', compact('data'));
    }

    public function create()
    {
        return view('dashboard.pages.send_notifications.create');
    }

    public function store(SendNotificationRequest $request)
    {

        $notification = $this->service->store($request->validated());

        $this->flash(__('Notification sent to :count users', ['count' => $notification->recipients]));

        return redirect()->route('Admin.send_notifications.index');
    }

    public function destroy($id)
    {
        $this->service->destroy($id);
        $this->flash(__('Notification deleted.'));

        return redirect()->route('Admin.send_notifications.index');
    }
}
