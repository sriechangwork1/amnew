<?php
/** @var array $people @var array $users @var string $pageTitle */
?>
<form method="post" action="<?= e(url('/travel/settings')) ?>">
    <?= csrf_field() ?>
    <section class="panel p-0 overflow-hidden mb-3">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>ชื่อ-สกุล</th>
                        <th>หน่วยงาน</th>
                        <th class="text-center">เจ้าหน้าที่</th>
                        <th>ผู้บังคับบัญชาขั้นต้น</th>
                        <th>ผู้อนุมัติ</th>
                        <th class="text-center">ผู้ปฏิบัติราชการแทน</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($people as $p): ?>
                    <tr>
                        <td class="fw-medium"><?= e($p['full_name']) ?></td>
                        <td class="small text-secondary"><?= e($p['department']) ?></td>
                        <td class="text-center">
                            <input class="form-check-input" type="checkbox" name="clerk[]" value="<?= (int) $p['id'] ?>"
                                   <?= $p['clerk'] ? 'checked' : '' ?> aria-label="เจ้าหน้าที่">
                        </td>
                        <td>
                            <select class="form-select form-select-sm" name="reviewer[<?= (int) $p['id'] ?>]" aria-label="ผู้บังคับบัญชาขั้นต้น">
                                <option value="">-</option>
                                <?php foreach ($users as $u): if ($u['id'] === $p['id']) continue; ?>
                                    <option value="<?= (int) $u['id'] ?>" <?= $p['reviewer_id'] === $u['id'] ? 'selected' : '' ?>><?= e($u['full_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td>
                            <select class="form-select form-select-sm" name="approver[<?= (int) $p['id'] ?>]" aria-label="ผู้อนุมัติ">
                                <option value="">-</option>
                                <?php foreach ($users as $u): if ($u['id'] === $p['id']) continue; ?>
                                    <option value="<?= (int) $u['id'] ?>" <?= $p['approver_id'] === $u['id'] ? 'selected' : '' ?>><?= e($u['full_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td class="text-center">
                            <input class="form-check-input" type="checkbox" name="delegate[]" value="<?= (int) $p['id'] ?>"
                                   <?= $p['delegate'] ? 'checked' : '' ?> aria-label="ผู้ปฏิบัติราชการแทน">
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <p class="small text-secondary mb-0">
            <i class="fa-solid fa-circle-info me-1"></i>
            ผู้ขอจะไม่สามารถพิจารณาคำขอของตนเองได้ ระบบตรวจสิทธิ์ทุกครั้งก่อนบันทึกความเห็น
        </p>
        <button class="btn btn-primary px-4">บันทึกการตั้งค่า</button>
    </div>
</form>
