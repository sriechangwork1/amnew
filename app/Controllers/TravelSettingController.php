<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Session;
use App\Models\TravelAdmin;

final class TravelSettingController extends Controller
{
    public function index(): void
    {
        $this->view('travel/settings', [
            'pageTitle' => 'ตั้งค่าขออนุญาตไปราชการ',
            'people'    => TravelAdmin::matrix(),
            'users'     => TravelAdmin::activeUsers(),
        ]);
    }

    public function save(): void
    {
        $validIds = array_column(TravelAdmin::activeUsers(), 'id');
        $pick = static fn (mixed $v): ?int => is_string($v) && ctype_digit($v) && in_array((int) $v, $validIds, true) ? (int) $v : null;
        $list = static fn (mixed $v): array => array_values(array_filter(
            array_map($pick, is_array($v) ? $v : []),
            static fn ($id): bool => $id !== null,
        ));

        $clerks = $list($_POST['clerk'] ?? []);
        $delegates = $list($_POST['delegate'] ?? []);

        $reviewers = is_array($_POST['reviewer'] ?? null) ? $_POST['reviewer'] : [];
        $approvers = is_array($_POST['approver'] ?? null) ? $_POST['approver'] : [];
        $assign = [];
        foreach ($validIds as $userId) {
            $assign[$userId] = [
                'reviewer' => $pick($reviewers[$userId] ?? null),
                'approver' => $pick($approvers[$userId] ?? null),
            ];
        }

        TravelAdmin::saveAll($clerks, $delegates, $assign);
        Session::flash('success', 'บันทึกการตั้งค่าขออนุญาตไปราชการแล้ว');
        redirect('/travel/settings');
    }
}
