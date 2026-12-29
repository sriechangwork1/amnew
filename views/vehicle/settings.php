<?php
/** @var array $vehicles @var array $types @var array $drivers @var array $staff @var array $roles @var string $pageTitle */
$tabId = 'vehicleSettingsTabs';
?>
<ul class="nav nav-pills mb-4 gap-2" id="<?= e($tabId) ?>" role="tablist">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-vehicles" type="button">ยานพาหนะ</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-types" type="button">ประเภทยานพาหนะ</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-drivers" type="button">พนักงานขับรถ</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-staff" type="button">เจ้าหน้าที่ / สิทธิ์อนุมัติ</button></li>
</ul>

<div class="tab-content">
    <!-- ยานพาหนะ -->
    <div class="tab-pane fade show active" id="tab-vehicles">
        <div class="row g-4">
            <div class="col-lg-8">
                <section class="panel p-0 overflow-hidden">
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead><tr><th>ประเภท</th><th>ชื่อ / รุ่น</th><th>ทะเบียน</th><th class="text-end">ที่นั่ง</th><th>สถานะ</th><th class="text-end">เปลี่ยนสถานะ</th></tr></thead>
                            <tbody>
                            <?php foreach ($vehicles as $v): ?>
                                <tr>
                                    <td><?= e($v['type_name']) ?></td>
                                    <td class="fw-medium"><?= e($v['name']) ?></td>
                                    <td><?= e($v['plate']) ?></td>
                                    <td class="text-end"><?= (int) $v['seats'] ?></td>
                                    <td><span class="status-pill <?= $v['active'] ? 'status-approved' : 'status-cancelled' ?>"><?= $v['active'] ? 'ใช้งานได้' : 'ปิดใช้งาน' ?></span></td>
                                    <td class="text-end">
                                        <form method="post" action="<?= e(url('/vehicles/settings/vehicles/' . $v['id'] . '/toggle')) ?>">
                                            <?= csrf_field() ?>
                                            <button class="btn btn-sm btn-outline-secondary">สลับ</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
            <div class="col-lg-4">
                <form method="post" action="<?= e(url('/vehicles/settings/vehicles')) ?>" class="panel">
                    <?= csrf_field() ?>
                    <h3 class="panel-title mb-3">เพิ่มยานพาหนะ</h3>
                    <label class="form-label small fw-medium" for="v_type">ประเภท</label>
                    <select id="v_type" name="type_id" class="form-select mb-2" required>
                        <?php foreach ($types as $t): if (!$t['active']) continue; ?>
                            <option value="<?= (int) $t['id'] ?>"><?= e($t['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input name="name" class="form-control mb-2" placeholder="ชื่อ / รุ่น เช่น รถตู้โดยสาร 03" maxlength="150" required>
                    <input name="plate" class="form-control mb-2" placeholder="หมายเลขทะเบียน" maxlength="30" required>
                    <div class="input-group mb-3">
                        <span class="input-group-text">ที่นั่ง</span>
                        <input name="seats" type="number" min="0" max="100" value="0" class="form-control" required>
                    </div>
                    <button class="btn btn-primary w-100">บันทึกยานพาหนะ</button>
                </form>
            </div>
        </div>
    </div>

    <!-- ประเภท -->
    <div class="tab-pane fade" id="tab-types">
        <div class="row g-4">
            <div class="col-lg-8">
                <section class="panel p-0 overflow-hidden">
                    <table class="table align-middle mb-0">
                        <thead><tr><th>ลำดับ</th><th>ประเภท</th><th>สถานะ</th><th class="text-end">เปลี่ยนสถานะ</th></tr></thead>
                        <tbody>
                        <?php foreach ($types as $t): ?>
                            <tr>
                                <td><?= (int) $t['id'] ?></td>
                                <td class="fw-medium"><?= e($t['name']) ?></td>
                                <td><span class="status-pill <?= $t['active'] ? 'status-approved' : 'status-cancelled' ?>"><?= $t['active'] ? 'ใช้งาน' : 'ปิดใช้งาน' ?></span></td>
                                <td class="text-end">
                                    <form method="post" action="<?= e(url('/vehicles/settings/types/' . $t['id'] . '/toggle')) ?>">
                                        <?= csrf_field() ?>
                                        <button class="btn btn-sm btn-outline-secondary">สลับ</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </section>
            </div>
            <div class="col-lg-4">
                <form method="post" action="<?= e(url('/vehicles/settings/types')) ?>" class="panel">
                    <?= csrf_field() ?>
                    <h3 class="panel-title mb-3">เพิ่มประเภท</h3>
                    <input name="name" class="form-control mb-3" placeholder="เช่น รถยนต์นั่งส่วนกลาง" maxlength="100" required>
                    <button class="btn btn-primary w-100">บันทึกประเภท</button>
                </form>
            </div>
        </div>
    </div>

    <!-- พนักงานขับรถ -->
    <div class="tab-pane fade" id="tab-drivers">
        <div class="row g-4">
            <div class="col-lg-8">
                <section class="panel p-0 overflow-hidden">
                    <table class="table align-middle mb-0">
                        <thead><tr><th>ชื่อ-สกุล</th><th>โทรศัพท์</th><th>สถานะ</th><th class="text-end">เปลี่ยนสถานะ</th></tr></thead>
                        <tbody>
                        <?php foreach ($drivers as $d): ?>
                            <tr>
                                <td class="fw-medium"><?= e($d['full_name']) ?></td>
                                <td><?= e($d['phone'] ?: '-') ?></td>
                                <td><span class="status-pill <?= $d['active'] ? 'status-approved' : 'status-cancelled' ?>"><?= $d['active'] ? 'ปฏิบัติงาน' : 'ไม่ปฏิบัติงาน' ?></span></td>
                                <td class="text-end">
                                    <form method="post" action="<?= e(url('/vehicles/settings/drivers/' . $d['id'] . '/toggle')) ?>">
                                        <?= csrf_field() ?>
                                        <button class="btn btn-sm btn-outline-secondary">สลับ</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </section>
            </div>
            <div class="col-lg-4">
                <form method="post" action="<?= e(url('/vehicles/settings/drivers')) ?>" class="panel">
                    <?= csrf_field() ?>
                    <h3 class="panel-title mb-3">เพิ่มพนักงานขับรถ</h3>
                    <input name="full_name" class="form-control mb-2" placeholder="ชื่อ-สกุล" maxlength="150" required>
                    <input name="phone" class="form-control mb-3" placeholder="โทรศัพท์ (ถ้ามี)" maxlength="30">
                    <button class="btn btn-primary w-100">บันทึกพนักงานขับรถ</button>
                </form>
            </div>
        </div>
    </div>

    <!-- สิทธิ์ -->
    <div class="tab-pane fade" id="tab-staff">
        <form method="post" action="<?= e(url('/vehicles/settings/permissions')) ?>">
            <?= csrf_field() ?>
            <section class="panel p-0 overflow-hidden mb-3">
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>ชื่อ-สกุล</th>
                                <th>หน่วยงาน</th>
                                <?php foreach ($roles as $label): ?>
                                    <th class="text-center"><?= e($label) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($staff as $person): ?>
                            <tr>
                                <td class="fw-medium"><?= e($person['full_name']) ?></td>
                                <td class="small text-secondary"><?= e($person['department']) ?></td>
                                <?php foreach ($roles as $key => $label): ?>
                                    <td class="text-center">
                                        <input class="form-check-input" type="checkbox" name="perm[<?= (int) $person['id'] ?>][]"
                                               value="<?= e($key) ?>" <?= in_array($key, $person['roles'], true) ? 'checked' : '' ?>
                                               aria-label="<?= e($label) ?>">
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
            <div class="d-flex justify-content-between align-items-center">
                <p class="small text-secondary mb-0">
                    <i class="fa-solid fa-circle-info me-1"></i>
                    ผู้ขอใช้รถจะไม่สามารถพิจารณาคำขอของตนเองได้ ระบบจะตรวจสอบสิทธิ์ทุกครั้งก่อนบันทึกการพิจารณา
                </p>
                <button class="btn btn-primary px-4">บันทึกสิทธิ์</button>
            </div>
        </form>
    </div>
</div>
