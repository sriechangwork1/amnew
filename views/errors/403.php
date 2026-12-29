<?php $code = 403; $title = 'ไม่มีสิทธิ์เข้าถึง'; $desc = $message ?: 'คุณไม่มีสิทธิ์ดำเนินการนี้'; ?>
<div class="error-card text-center">
    <div class="error-code"><?= $code ?></div>
    <h1 class="h4 mt-2"><?= e($title) ?></h1>
    <p class="text-secondary"><?= e($desc) ?></p>
    <a class="btn btn-primary" href="<?= e(url('/dashboard')) ?>">กลับหน้าหลัก</a>
</div>
