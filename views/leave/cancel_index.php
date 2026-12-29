<?php /** @var array $leaves */ use App\Models\LeaveRequest; ?>
<section class="panel p-0 overflow-hidden">
    <?php if ($leaves === []): ?>
        <div class="empty-state"><i class="fa-regular fa-calendar"></i><p>ไม่มีการลาที่ได้รับอนุมัติแล้ว</p></div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>เลขที่</th><th>ประเภท</th><th>ช่วงวันที่</th><th class="text-end">วันทำการ</th><th class="text-end">ยกเลิกแล้ว</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($leaves as $r): ?>
                <tr>
                    <td class="fw-medium"><a href="<?= e(url('/leave/requests/' . $r['id'])) ?>" class="text-decoration-none"><?= e(leave_no((int) $r['id'])) ?></a></td>
                    <td><?= e(LeaveRequest::TYPES[$r['leave_type']]) ?></td>
                    <td><?= e(thai_date($r['start_date'])) ?> – <?= e(thai_date($r['end_date'])) ?></td>
                    <td class="text-end"><?= e(fmt_days($r['days'])) ?></td>
                    <td class="text-end"><?= e(fmt_days($r['cancelled_days'])) ?></td>
                    <td class="text-end"><?php if ((float) $r['cancelled_days'] < (float) $r['days']): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('/leave/cancel/create?ref=' . $r['id'])) ?>">ขอยกเลิก</a><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>
