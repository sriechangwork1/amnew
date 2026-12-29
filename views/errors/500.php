<?php $code = 500; $title = 'เกิดข้อผิดพลาดของระบบ'; $desc = 'ทีมงานได้รับแจ้งเหตุการณ์นี้แล้ว กรุณาลองใหม่ภายหลัง'; ?>
<div class="error-card text-center">
    <div class="error-code"><?= $code ?></div>
    <h1 class="h4 mt-2"><?= e($title) ?></h1>
    <p class="text-secondary"><?= e($desc) ?></p>
</div>
