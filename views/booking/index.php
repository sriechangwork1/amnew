<?php
/** @var array $bookings @var string $filter @var bool $isOfficer @var int|null $userId @var string $pageTitle */
$tabs = ['' => 'ทั้งหมด', 'pending' => 'รออนุมัติ', 'approved' => 'อนุมัติแล้ว', 'rejected' => 'ไม่อนุมัติ', 'cancelled' => 'ยกเลิกแล้ว'];
ob_start(); ?>
<?php if ($isOfficer): ?>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('/export/bookings.xlsx')) ?>"><i class="fa-solid fa-file-excel me-1"></i> Excel</a>
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('/export/bookings.pdf')) ?>"><i class="fa-solid fa-file-pdf me-1"></i> PDF</a>
<?php endif; ?>
<a class="btn btn-primary btn-sm" href="<?= e(url('/bookings/create')) ?>"><i class="fa-solid fa-plus me-1"></i> ขอจองห้อง</a>
<?php $headerActions = ob_get_clean(); ?>

<div class="d-flex flex-wrap gap-2 mb-3">
    <?php foreach ($tabs as $key => $label): ?>
        <a href="?status=<?= e($key) ?>" class="filter-chip <?= $filter === $key ? 'is-active' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<section class="panel p-0 overflow-hidden">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" data-table>
            <thead>
                <tr>
                    <th>วันที่ / เวลา</th>
                    <th>ห้องประชุม</th>
                    <th>วัตถุประสงค์</th>
                    <th class="text-end">ผู้เข้าร่วม</th>
                    <th>ผู้จอง</th>
                    <th>สถานะ</th>
                    <th class="text-end">การดำเนินการ</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($bookings as $b): ?>
                <tr>
                    <td>
                        <div class="fw-medium"><?= e(thai_date($b['date'])) ?></div>
                        <div class="small text-secondary"><?= e(fmt_time_range($b['start'], $b['end'])) ?></div>
                    </td>
                    <td><?= e($b['room_name']) ?></td>
                    <td>
                        <a href="<?= e(url('/bookings/' . $b['id'])) ?>" class="link-dark fw-medium text-decoration-none"><?= e($b['purpose']) ?></a>
                        <?php if (!empty($b['services'])): ?>
                            <div class="small text-secondary"><?= e(implode(' · ', $b['services'])) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="text-end"><?= (int) $b['attendees'] ?></td>
                    <td>
                        <div><?= e($b['requester_name']) ?></div>
                        <div class="small text-secondary"><?= e($b['requester_dept']) ?></div>
                    </td>
                    <td><span class="status-pill status-<?= e($b['status']) ?>"><?= e(status_label($b['status'])) ?></span></td>
                    <td class="text-end text-nowrap">
                        <?php if ($isOfficer && $b['status'] === 'pending'): ?>
                            <button type="button" class="btn btn-sm btn-success"
                                    data-decide="approve" data-action="<?= e(url('/bookings/' . $b['id'] . '/approve')) ?>">อนุมัติ</button>
                            <button type="button" class="btn btn-sm btn-outline-danger"
                                    data-decide="reject" data-action="<?= e(url('/bookings/' . $b['id'] . '/reject')) ?>">ไม่อนุมัติ</button>
                        <?php elseif (!$isOfficer && $b['status'] === 'pending' && $b['user_id'] === $userId): ?>
                            <form method="post" action="<?= e(url('/bookings/' . $b['id'] . '/cancel')) ?>" data-confirm="ยืนยันยกเลิกคำขอนี้หรือไม่?" class="d-inline">
                                <?= csrf_field() ?>
                                <button class="btn btn-sm btn-outline-secondary">ยกเลิกคำขอ</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
