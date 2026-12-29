<?php /** @var array $people @var array $users */ require __DIR__ . '/_tabs.php'; ?>
<form method="post" action="<?= e(url('/leave/settings/assign')) ?>">
    <?= csrf_field() ?>
    <section class="panel p-0 overflow-hidden mb-3">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>ชื่อ-สกุล</th><th>หน่วยงาน</th><th>ผู้บังคับบัญชาขั้นต้น (เห็นชอบ)</th><th>ผู้อนุมัติ</th></tr></thead>
                <tbody>
                <?php foreach ($people as $p): ?>
                    <tr>
                        <td class="fw-medium"><?= e($p['full_name']) ?></td><td class="small text-secondary"><?= e($p['department']) ?></td>
                        <?php foreach (['reviewer' => 'ผู้บังคับบัญชาขั้นต้น', 'approver' => 'ผู้อนุมัติ'] as $role => $label): ?>
                        <td><select class="form-select form-select-sm" name="<?= $role ?>[<?= (int) $p['id'] ?>]" aria-label="<?= e($label . 'ของ ' . $p['full_name']) ?>">
                            <option value="">-</option>
                            <?php foreach ($users as $u): if ($u['id'] === (int) $p['id']) continue; ?><option value="<?= (int) $u['id'] ?>" <?= (int) $p[$role . '_id'] === $u['id'] ? 'selected' : '' ?>><?= e($u['full_name']) ?></option><?php endforeach; ?>
                        </select></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <p class="small text-secondary mb-0">มีผลกับคำขอใหม่เท่านั้น ผอ.โรงเรียนกำหนดในแท็บ "ผู้อนุมัติ ผอ.โรงเรียน"</p>
        <button class="btn btn-primary px-4">บันทึกการตั้งค่า</button>
    </div>
</form>
