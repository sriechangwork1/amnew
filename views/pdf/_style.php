<?php /** @var string[] $colors  main, dark, soft: colours of the module */ [$main, $dark, $soft] = $colors; ?>
<style>
    body { font-family: garuda, sans-serif; font-size: 11pt; color: #1d2a2b; line-height: 1.6; }
    h1 { font-size: 16pt; margin: 0 0 4px 0; color: <?= $dark ?>; }
    .band { border-top: 3px solid <?= $main ?>; font-size: 1pt; line-height: 1; margin-bottom: 8px; }
    .heading { color: <?= $dark ?>; font-weight: bold; }
    .center { text-align: center; }
    .right { text-align: right; }
    .sub { color: #5b6b6d; margin-bottom: 12px; font-size: 10pt; }
    .para { text-indent: 2.2cm; margin: 0 0 6px 0; }
    table.grid { width: 100%; border-collapse: collapse; margin: 8px 0; }
    table.grid th { background: <?= $main ?>; color: #fff; padding: 5px 6px; font-size: 10pt; text-align: left; }
    table.grid td { border-bottom: 1px solid <?= $soft ?>; padding: 4px 6px; vertical-align: top; font-size: 10pt; }
    table.plain td { padding: 2px 6px 2px 0; vertical-align: top; }
    table.plain td.label { color: <?= $dark ?>; }
    table.grid th.num, table.grid td.num { text-align: right; }
</style>
