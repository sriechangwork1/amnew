<?php /** @var array $r */ use App\Models\LeaveRequest; ?>
<span class="status-pill status-<?= e($r['status']) ?>"><?= e(LeaveRequest::statusLabel($r['status'])) ?></span>
<?php if ($r['kind'] === 'leave' && (float) $r['cancelled_days'] > 0): ?>
    <div class="small text-secondary">ยกเลิกแล้ว <?= e(fmt_days($r['cancelled_days'])) ?> วัน</div>
<?php endif; ?>
