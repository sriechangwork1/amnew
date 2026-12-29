<?php
/** @var array $rooms @var string $pageTitle */ ?>
<section class="panel p-0 overflow-hidden">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>ชื่อห้องประชุม</th>
                    <th>ความจุ</th>
                    <th>อุปกรณ์ประจำห้อง</th>
                    <th class="text-end">สถานะการใช้งาน</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rooms as $room): ?>
                <tr>
                    <td class="fw-medium"><i class="fa-solid fa-location-dot text-secondary me-2"></i><?= e($room['name']) ?></td>
                    <td><?= (int) $room['capacity'] ?> คน</td>
                    <td>
                        <?php foreach ($room['equipment'] as $eq): ?>
                            <span class="equip-tag"><?= e($eq) ?></span>
                        <?php endforeach; ?>
                    </td>
                    <td class="text-end">
                        <form method="post" action="<?= e(url('/rooms/' . $room['id'] . '/toggle')) ?>" class="d-inline-flex align-items-center gap-2"
                              data-confirm="<?= $room['active'] ? 'ปิดใช้งานห้องนี้ชั่วคราวหรือไม่?' : 'เปิดใช้งานห้องนี้หรือไม่?' ?>">
                            <?= csrf_field() ?>
                            <span class="small <?= $room['active'] ? 'text-success' : 'text-danger' ?>">
                                <?= $room['active'] ? 'เปิดใช้งาน' : 'ปิดใช้งาน' ?>
                            </span>
                            <button type="submit" class="switch <?= $room['active'] ? 'is-on' : '' ?>" role="switch"
                                    aria-checked="<?= $room['active'] ? 'true' : 'false' ?>" aria-label="สลับสถานะ"><span></span></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
