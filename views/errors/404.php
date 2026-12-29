<?php $code = 404; $title = 'ไม่พบหน้าที่ต้องการ'; $desc = 'ลิงก์อาจไม่ถูกต้องหรือรายการถูกลบแล้ว'; ?>
<div class="error-card text-center">
    <div class="error-code"><?= $code ?></div>
    <h1 class="h4 mt-2"><?= e($title) ?></h1>
    <p class="text-secondary"><?= e($desc) ?></p>
    <a class="btn btn-primary" href="<?= e(url('/dashboard')) ?>">กลับหน้าหลัก</a>
</div>
