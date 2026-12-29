<?php /** Choice of a ready-made time range. @var string $period  selected key, or "custom" */ ?>
<fieldset class="col-12">
    <legend class="form-label fw-medium fs-6 mb-2">ช่วงเวลา</legend>
    <div class="period-grid">
        <?php foreach (config('periods') as $key => $p): ?>
            <label class="service-chip">
                <input type="radio" name="period" value="<?= e($key) ?>" data-half="<?= $p['half'] ? 1 : 0 ?>" <?= $period === $key ? 'checked' : '' ?>>
                <i class="<?= e($p['icon']) ?>"></i>
                <span><?= e($p['label']) ?><small class="d-block text-secondary"><?= e(str_replace(':', '.', implode('–', $p['time']))) ?> น.</small></span>
            </label>
        <?php endforeach; ?>
        <label class="service-chip">
            <input type="radio" name="period" value="custom" data-half="0" <?= $period === 'custom' ? 'checked' : '' ?>>
            <i class="fa-regular fa-clock"></i>
            <span>กำหนดเวลาเอง<small class="d-block text-secondary">เลือกเวลาเริ่มและสิ้นสุด</small></span>
        </label>
    </div>
</fieldset>
