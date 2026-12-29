<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Models\Room;

final class RoomController extends Controller
{
    public function index(): void
    {
        $this->view('room/index', ['pageTitle' => 'ตั้งค่าห้องประชุม', 'rooms' => Room::all()]);
    }

    public function toggle(string $id): void
    {
        $room = Room::find((int) $id);
        if ($room === null) {
            abort(404);
        }
        Room::toggle((int) $id);
        Session::flash('success', "อัปเดตสถานะ {$room['name']} แล้ว");
        redirect('/rooms');
    }
}
