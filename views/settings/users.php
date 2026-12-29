<?php /** @var array $users */ ?>
<div class="d-flex justify-content-end mb-3"><a class="btn btn-primary" href="<?= e(url('/settings/users/create')) ?>"><i class="fa-solid fa-user-plus"></i> เพิ่มผู้ใช้งาน</a></div>
<section class="panel p-3">
    <div class="table-responsive">
        <table class="table align-middle mb-0" data-table>
            <thead><tr><th>ชื่อ-สกุล</th><th>ชื่อผู้ใช้</th><th>หน่วยงาน</th><th>สิทธิ์</th><th>เข้าระบบด้วย</th><th>เข้าล่าสุด</th><th>สถานะ</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <tr>
                    <td class="fw-medium"><?= e($u['full_name']) ?><div class="small text-secondary fw-normal"><?= e($u['position']) ?></div></td>
                    <td><?= e($u['username']) ?></td>
                    <td><?= e($u['department']) ?></td>
                    <td><?= $u['role'] === 'officer' ? 'เจ้าหน้าที่ระบบ' : 'ผู้ใช้งาน' ?></td>
                    <td><?= e(implode(', ', array_filter([$u['has_password'] ? 'รหัสผ่าน' : '', $u['has_thaid'] ? 'ThaID' : '']))) ?></td>
                    <td class="text-nowrap" data-order="<?= e($u['last_login_at'] ?? '') ?>"><?= $u['last_login_at'] === null ? '-' : e(fmt_datetime($u['last_login_at'])) ?></td>
                    <td><span class="status-pill <?= $u['is_active'] ? 'status-approved' : 'status-cancelled' ?>"><?= $u['is_active'] ? 'ใช้งาน' : 'ปิดใช้งาน' ?></span></td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= e(url("/settings/users/{$u['id']}/edit")) ?>" aria-label="แก้ไข <?= e($u['full_name']) ?>">แก้ไข</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
