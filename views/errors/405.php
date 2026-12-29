<?php $code = 405; $title = 'วิธีการร้องขอไม่ถูกต้อง'; $desc = 'กรุณาเข้าสู่หน้านี้ผ่านเมนูของระบบ'; ?>
<div class="error-card text-center">
    <div class="error-code"><?= $code ?></div>
    <h1 class="h4 mt-2"><?= e($title) ?></h1>
    <p class="text-secondary"><?= e($desc) ?></p>
    <a class="btn btn-primary" href="<?= e(url('/dashboard')) ?>">กลับหน้าหลัก</a>
</div>
