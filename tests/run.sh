#!/bin/bash
# ตรวจทุกอย่างก่อนส่งงาน: lint, smoke และ PHPUnit (แต่ละไฟล์ใช้ฐานข้อมูลของตัวเอง จึงรันพร้อมกันได้)
# ใช้ PHP ตัวอื่น: PHP=/path/to/php tests/run.sh
cd "$(dirname "$0")/.." || exit 1
PHP=${PHP:-$([ -x /Applications/XAMPP/xamppfiles/bin/php ] && echo /Applications/XAMPP/xamppfiles/bin/php || command -v php)}
out=$(mktemp -d); status=0; jobs=()
run() { local name=$1; shift; ( "$@" > "$out/$name" 2>&1 || { echo "exit $?" >> "$out/$name"; touch "$out/$name.failed"; } ) & jobs+=($!); }
lint() { find . -name '*.php' -not -path './vendor/*' -not -path './storage/*' -print0 | xargs -0 -P4 -n1 "$PHP" -l | grep -v '^No syntax errors'; [ "${PIPESTATUS[1]}" = 0 ]; }
run lint lint
command -v node > /dev/null && run js node --check public/assets/js/app.js
run smoke_travel "$PHP" tests/smoke_travel.php
run smoke_leave "$PHP" tests/smoke_leave.php
for f in tests/*Test.php; do n=$(basename "$f" .php); run "$n" env TEST_DB="room_booking_test_$n" "$PHP" vendor/bin/phpunit --no-progress "$f"; done
wait "${jobs[@]}"
for f in "$out"/*; do
    case $f in *.failed) continue;; esac
    if [ -e "$f.failed" ]; then status=1; echo "FAIL $(basename "$f")"; cat "$f"; else echo "ok   $(basename "$f") $(grep -aoE '\([0-9]+ tests?, [0-9]+ assertions?\)' "$f")"; fi
done
rm -rf "$out"; exit $status
