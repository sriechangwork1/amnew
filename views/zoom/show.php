<?php
/** @var array $b @var bool $isOfficer @var bool $canCancel @var bool $ended @var bool $canAuto @var array $freeAccounts @var bool $hasKey @var array $logs @var array $old */
$value = static fn (string $key): string => (string) ($old[$key] ?? $b[$key] ?? '');
$linkOpen = $isOfficer && $b['status'] === 'approved' && !$ended && !$b['is_auto']; ?>
<div class="row g-4">
    <div class="col-lg-8">
        <section class="panel">
            <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
                <h2 class="h4 fw-semibold mb-0"><?= e($b['topic']) ?></h2>
                <span class="status-pill status-<?= e($b['status']) ?>"><?= e(status_label($b['status'])) ?></span>
            </div>
            <?php if ($b['status'] === 'approved'): ?>
                <div class="zoom-link mb-4">
                    <?php if ($b['join_url']): ?>
                        <div class="d-flex flex-wrap gap-2 mb-2">
                            <a class="btn btn-primary" href="<?= e($b['join_url']) ?>" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-video me-1"></i> เข้าร่วมประชุม</a>
                            <button type="button" class="btn btn-outline-secondary" data-copy="<?= e($b['join_url']) ?>"><i class="fa-regular fa-copy me-1"></i> <span>คัดลอกลิงก์</span></button>
                        </div>
                        <div class="text-break small"><?= e($b['join_url']) ?></div>
                        <?php if ($b['meeting_id']): ?><div class="mt-2">Meeting ID: <strong><?= e($b['meeting_id']) ?></strong></div><?php endif; ?>
                        <?php if ($b['passcode']): ?><div>รหัสผ่าน: <strong><?= e($b['passcode']) ?></strong></div><?php endif; ?>
                    <?php else: ?>
                        <i class="fa-solid fa-hourglass-half me-1"></i> <?= $ended ? 'รายการนี้ไม่มีลิงก์' : 'อนุมัติแล้ว กำลังรอลิงก์ประชุม' ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if ($hasKey): ?>
                <div class="zoom-link mb-4">
                    <h3 class="panel-title mb-2"><i class="fa-solid fa-key me-1"></i> Host Key</h3>
                    <?php if ($b['host_key']): ?>
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <strong class="fs-3"><?= e($b['host_key']) ?></strong>
                            <button type="button" class="btn btn-outline-secondary btn-sm" data-copy="<?= e($b['host_key']) ?>"><i class="fa-regular fa-copy me-1"></i> <span>คัดลอก</span></button>
                        </div>
                        <div class="small">เข้าห้องประชุม แล้วเปิด Participants (ผู้เข้าร่วม) &gt; Claim Host กรอกเลขนี้ อย่าส่งต่อให้ผู้เข้าประชุมคนอื่น</div>
                    <?php else: ?>
                        <div class="small">ยังไม่ได้ Host Key กรุณากดขอก่อนเริ่มประชุม</div>
                    <?php endif; ?>
                    <?php if (!$b['host_key'] || $isOfficer): ?>
                        <form method="post" class="mt-2" action="<?= e(url("/zoom/{$b['id']}/host-key")) ?>" <?= $b['host_key'] ? 'data-confirm="เลขเดิมของบัญชีนี้จะใช้ไม่ได้ และทุกการจองที่รอใช้บัญชีนี้จะเห็นเลขใหม่ ยืนยันหรือไม่?"' : '' ?>><?= csrf_field() ?>
                            <button class="btn btn-sm <?= $b['host_key'] ? 'btn-outline-secondary' : 'btn-primary' ?>"><?= $b['host_key'] ? 'เลขใช้ไม่ได้ เปลี่ยนเลขใหม่' : 'ขอรับ Host Key' ?></button></form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <dl class="detail-grid">
                <dt>วันที่</dt><dd><?= e(thai_date($b['date'], true)) ?></dd>
                <dt>เวลา</dt><dd><?= e(fmt_time_range($b['start'], $b['end'])) ?></dd>
                <dt>ใช้สำหรับ</dt><dd><?= e($b['purpose']) ?></dd>
                <dt>บัญชี Zoom</dt><dd><?= e($b['account_name']) ?></dd>
                <dt>ผู้จอง</dt><dd><?= e($b['requester_name']) ?> · <?= e($b['organization']) ?></dd>
                <dt>โทรศัพท์</dt><dd><?= e($b['phone']) ?></dd>
                <dt>Line ID</dt><dd><?= e($b['line_id']) ?></dd>
                <?php if ($b['approver_name']): ?><dt>ผู้พิจารณา</dt><dd><?= e($b['approver_name']) ?></dd><?php endif; ?>
                <?php if ($b['remark']): ?><dt>หมายเหตุ</dt><dd><?= e($b['remark']) ?></dd><?php endif; ?>
            </dl>
        </section>
        <section class="panel mt-4">
            <h3 class="panel-title mb-3">ประวัติ</h3>
            <?php foreach ($logs as $l): ?>
                <div class="border-top py-2"><span class="fw-medium"><?= e(log_label($l['action'])) ?></span> <span class="small text-secondary"><?= e($l['full_name']) ?> · <?= e(fmt_datetime($l['created_at'])) ?></span>
                    <?php if ($l['note'] && ($isOfficer || !str_ends_with($l['action'], '_failed'))): ?><div class="small"><?= e($l['note']) ?></div><?php endif; ?></div>
            <?php endforeach; ?>
        </section>
    </div>
    <div class="col-lg-4">
        <?php if ($linkOpen): ?>
            <section class="panel mb-4">
                <h3 class="panel-title mb-3">ลิงก์ Zoom</h3>
                <?php if ($canAuto && !$b['join_url']): ?>
                    <form method="post" action="<?= e(url("/zoom/{$b['id']}/meeting")) ?>"><?= csrf_field() ?>
                        <button class="btn btn-primary w-100"><i class="fa-solid fa-wand-magic-sparkles me-1"></i> ให้ระบบสร้างห้อง</button></form>
                    <p class="small text-secondary my-3 text-center">หรือวางลิงก์เอง</p>
                <?php endif; ?>
                <form method="post" action="<?= e(url("/zoom/{$b['id']}/link")) ?>">
                    <?= csrf_field() ?>
                    <label class="form-label fw-medium" for="join_url">ลิงก์เข้าร่วมประชุม</label>
                    <input id="join_url" type="url" name="join_url" class="form-control" maxlength="500" value="<?= e($value('join_url')) ?>" placeholder="https://zoom.us/j/..." required>
                    <label class="form-label fw-medium mt-3" for="meeting_id">Meeting ID</label>
                    <input id="meeting_id" name="meeting_id" class="form-control" maxlength="20" value="<?= e($value('meeting_id')) ?>" placeholder="เว้นว่างได้ ระบบอ่านจากลิงก์">
                    <label class="form-label fw-medium mt-3" for="passcode">รหัสผ่าน</label>
                    <input id="passcode" name="passcode" class="form-control" maxlength="50" value="<?= e($value('passcode')) ?>" autocomplete="off">
                    <button class="btn btn-outline-primary w-100 mt-3">บันทึกและส่งอีเมลให้ผู้จอง</button>
                </form>
            </section>
        <?php endif; ?>
        <section class="panel">
            <h3 class="panel-title mb-3">การดำเนินการ</h3>
            <?php if (array_diff(array_column($freeAccounts, 'id'), [$b['account_id']]) !== []): ?>
                <form method="post" action="<?= e(url("/zoom/{$b['id']}/account")) ?>" class="mb-3"><?= csrf_field() ?>
                    <label class="form-label fw-medium" for="account_id">บัญชี Zoom ที่ว่าง</label>
                    <div class="d-flex gap-2">
                        <select id="account_id" name="account_id" class="form-select"><?php foreach ($freeAccounts as $a): ?><option value="<?= (int) $a['id'] ?>" <?= $a['id'] === $b['account_id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?></select>
                        <button class="btn btn-outline-primary">เปลี่ยน</button>
                    </div></form>
            <?php endif; ?>
            <?php if ($isOfficer && $b['status'] === 'pending'): ?>
                <button type="button" class="btn btn-success w-100 mb-2" data-decide="approve" data-action="<?= e(url("/zoom/{$b['id']}/approve")) ?>">อนุมัติ<?= $canAuto ? 'และสร้างห้อง' : '' ?></button>
                <button type="button" class="btn btn-outline-danger w-100 mb-2" data-decide="reject" data-action="<?= e(url("/zoom/{$b['id']}/reject")) ?>">ไม่อนุมัติ</button>
            <?php endif; ?>
            <?php if ($canCancel): ?>
                <form method="post" action="<?= e(url("/zoom/{$b['id']}/cancel")) ?>" data-confirm="ยืนยันยกเลิกการจองนี้หรือไม่?"><?= csrf_field() ?><button class="btn btn-outline-secondary w-100 mb-2">ยกเลิกการจอง</button></form>
            <?php endif; ?>
            <a href="<?= e(url('/zoom')) ?>" class="btn btn-outline-secondary w-100">กลับไปรายการจอง</a>
        </section>
    </div>
</div>
