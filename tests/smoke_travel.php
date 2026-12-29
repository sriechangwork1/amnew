<?php

declare(strict_types=1);

/** Travel and storage rules that need no database: php tests/smoke_travel.php */

use App\Core\Validator;
use App\Models\TravelRequest;
use App\Services\Storage\LocalStorage;
use App\Services\TravelService;

require __DIR__ . '/smoke.php';

check('stage order', array_column(TravelService::STAGES, 'next') === ['clerk_checked', 'reviewed', 'approved']);
check('actors', array_column(TravelService::STAGES, 'actor') === ['clerk', 'reviewer', 'approver']);
check('real date accepted', !Validator::make(['d' => '2028-02-29'], ['d' => 'date'])->fails());
check('impossible date refused', Validator::make(['d' => '2027-02-29'], ['d' => 'date'])->fails());
check('unknown column refused', throws(static fn () => TravelRequest::update(1, 'submitted', 'approved', ['user_id' => 2], true)));

$dir = sys_get_temp_dir() . '/amnew-smoke-' . bin2hex(random_bytes(4));
$store = new LocalStorage($dir);
$source = (string) tempnam(sys_get_temp_dir(), 'smk');
file_put_contents($source, 'data');
$id = $store->put($source, 'x.pdf', 'application/pdf', '');
check('random stored name', preg_match('/^[a-f0-9]{32}\.pdf$/', $id) === 1);
check('round trip', $store->get($id) === 'data');
foreach (['../../.env', '/etc/passwd', "{$id}/../x", str_repeat('a', 32) . '.pdf'] as $bad) {
    check("path refused: {$bad}", $store->path($bad) === null);
}
$store->delete($id);
check('deleted', $store->path($id) === null);
unlink($source);
rmdir($dir);
check('escaping', e('<script>"\'') === '&lt;script&gt;&quot;&#039;');
finish();
