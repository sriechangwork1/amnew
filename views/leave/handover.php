<?php
/** Only what the person taking over needs: no reason, contact details or attachments. @var array $requests */
use App\Models\LeaveRequest;
?>
<section class="panel p-0 overflow-hidden">
    <?php if ($requests === []): ?>
        <div class="empty-state"><i class="fa-regular fa-handshake"></i><p>ไม่มีรายการรับมอบงาน</p></div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>เลขที่</th><th>ผู้มอบงาน</th><th>ช่วงวันที่</th><th class="text-end">วันทำการ</th><th>สถานะคำขอ</th><th class="text-end">การรับมอบ</th></tr></thead>
            <tbody>
            <?php foreach ($requests as $r): ?>
                <tr>
                    <td class="fw-medium"><?= e(leave_no((int) $r['id'])) ?></td>
                    <td><?= e($r['requester_name']) ?><div class="small text-secondary"><?= e($r['requester_dept']) ?></div></td>
                    <td><?= e(thai_date($r['start_date'])) ?> – <?= e(thai_date($r['end_date'])) ?></td>
                    <td class="text-end"><?= e(fmt_days($r['days'])) ?></td>
                    <td><?= e(LeaveRequest::statusLabel($r['status'])) ?></td>
                    <td class="text-end">
                        <?php if ($r['handover_confirmed']): ?>
                            <span class="status-pill status-approved">รับมอบงานแล้ว</span>
                        <?php elseif ($r['status'] === 'submitted'): ?>
                            <form method="post" action="<?= e(url('/leave/handover/' . $r['id'] . '/confirm')) ?>" data-confirm="ยืนยันรับมอบงานจาก <?= e($r['requester_name']) ?>?" class="d-inline">
                                <?= csrf_field() ?><button class="btn btn-sm btn-primary">ยืนยันรับมอบ</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>
