/* global Swal, Chart, $ */
(function () {
    'use strict';

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const body = document.body;

    const toast = (icon, title) => Swal.fire({
        toast: true, position: 'top-end', icon, title,
        showConfirmButton: false, timer: 3200, timerProgressBar: true,
    });

    // Flash messages rendered by the server as data attributes (no inline scripts).
    if (body.dataset.flashSuccess) toast('success', body.dataset.flashSuccess);
    if (body.dataset.flashError) toast('error', body.dataset.flashError);

    const accent = getComputedStyle(document.body).getPropertyValue('--accent').trim();

    // Charts: configuration is generated server-side and stored in data-chart.
    if (window.Chart) {
        Chart.defaults.font.family = "'Sarabun', system-ui, sans-serif";
        Chart.defaults.color = '#64716f';
        document.querySelectorAll('canvas[data-chart]').forEach((el) => {
            try {
                new Chart(el, JSON.parse(el.dataset.chart));
            } catch (err) {
                console.error('Chart config invalid', err);
            }
        });
    }

    // DataTables with Thai labels.
    if (window.jQuery && $.fn.DataTable) {
        $('table[data-table]').DataTable({
            pageLength: 10,
            order: [],
            language: {
                search: 'ค้นหา:',
                lengthMenu: 'แสดง _MENU_ รายการ',
                info: 'แสดง _START_ ถึง _END_ จาก _TOTAL_ รายการ',
                infoEmpty: 'ไม่มีข้อมูล',
                zeroRecords: 'ไม่พบรายการที่ค้นหา',
                paginate: { previous: 'ก่อนหน้า', next: 'ถัดไป' },
            },
        });
    }

    // Vehicle approval form: data-set-decision buttons set the hidden "decision" field after confirmation.
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-set-decision]');
        if (!button) return;
        event.preventDefault();
        const form = button.closest('form');
        const decision = button.dataset.setDecision;
        const remark = form.querySelector('[name="remark"]');
        if (decision === 'reject' && (!remark || remark.value.trim() === '')) {
            Swal.fire({ icon: 'warning', title: 'กรุณาระบุเหตุผลในการไม่อนุมัติ', confirmButtonColor: accent });
            if (remark) remark.focus();
            return;
        }
        const isApprove = decision === 'approve';
        Swal.fire({
            title: isApprove ? 'ยืนยันการพิจารณาอนุมัติ?' : 'ยืนยันการไม่อนุมัติ?',
            icon: isApprove ? 'question' : 'warning',
            showCancelButton: true,
            confirmButtonText: 'ยืนยัน',
            cancelButtonText: 'ยกเลิก',
            confirmButtonColor: isApprove ? accent : '#b3261e',
        }).then((result) => {
            if (!result.isConfirmed) return;
            form.querySelector('[name="decision"]').value = decision;
            form.submit();
        });
    });

    // The leave menu is long: keep the current page visible in the sidebar.
    const nav = document.getElementById('main-nav');
    const current = nav?.querySelector('.nav-link-item.is-active');
    if (current) nav.scrollTop = Math.max(0, current.offsetTop - nav.offsetTop - nav.clientHeight / 2);

    // Main menu is collapsed on small screens.
    document.querySelector('[data-nav-toggle]')?.addEventListener('click', (event) => {
        const open = document.getElementById('main-nav').classList.toggle('is-open');
        event.currentTarget.setAttribute('aria-expanded', String(open));
    });

    // Selects with data-nav navigate to the base URL plus the selected value.
    document.querySelectorAll('select[data-nav]').forEach((select) => {
        select.addEventListener('change', () => {
            window.location = select.dataset.nav + encodeURIComponent(select.value);
        });
    });

    // Submit a POST form built on the fly (used by the approve/reject prompt).
    function postForm(action, fields) {
        const form = document.createElement('form');
        form.method = 'post';
        form.action = action;
        const add = (name, value) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            form.appendChild(input);
        };
        add('_token', csrfToken);
        Object.entries(fields).forEach(([k, v]) => add(k, v));
        document.body.appendChild(form);
        form.submit();
    }

    // "Select all" checkbox: data-check-all holds the name of the checkboxes it controls.
    document.querySelectorAll('[data-check-all]').forEach((all) => {
        const boxes = [...all.closest('form').querySelectorAll(`input[name="${all.dataset.checkAll}"]`)];
        all.addEventListener('change', () => boxes.forEach((box) => { box.checked = all.checked; }));
        boxes.forEach((box) => box.addEventListener('change', () => {
            all.checked = boxes.every((b) => b.checked);
            all.indeterminate = !all.checked && boxes.some((b) => b.checked);
        }));
    });

    // Booking and vehicle forms: time fields only for "custom", and one date for half a day. The server applies the same rules.
    document.querySelectorAll('form[data-period-form]').forEach((form) => {
        const show = (name, visible) => form.querySelectorAll(`[data-period-${name}]`).forEach((el) => { el.hidden = !visible; });
        const start = form.querySelector('[name="start_date"]');
        const end = form.querySelector('[name="end_date"]');
        const render = () => {
            const chosen = form.querySelector('[name="period"]:checked');
            const half = chosen?.dataset.half === '1';
            show('custom', chosen?.value === 'custom');
            show('range', !half);
            show('half', half);
        };
        form.addEventListener('change', (event) => {
            if (event.target === start && end && start.value && (!end.value || end.value < start.value)) end.value = start.value;
            render();
        });
        render();
    });

    // Leave forms: fields for the chosen type, and a working-day hint counted by the server.
    document.querySelectorAll('form[data-leave-form]').forEach((form) => {
        const start = form.querySelector('[name="start_date"]');
        const end = form.querySelector('[name="end_date"]');
        const type = () => form.querySelector('[name="leave_type"]:checked')?.value ?? '';
        const fmt = (n) => String(Math.round(n * 10) / 10);
        let days = null;
        let request = 0;

        const render = () => {
            form.querySelectorAll('[data-show-for]').forEach((el) => { el.hidden = el.dataset.showFor !== type(); });
            form.querySelector('[data-days]').textContent = days === null ? '-' : fmt(days);
            form.querySelectorAll('[data-stat]').forEach((row) => {
                const now = row.dataset.stat === type() && days ? days : 0;
                row.querySelector('[data-now]').textContent = now ? fmt(now) : '-';
                row.querySelector('[data-sum]').textContent = fmt(Number(row.dataset.taken) + now);
            });
        };
        const count = async () => {
            const current = ++request;
            days = null;
            if (start.value && end.value) {
                try {
                    const query = new URLSearchParams({ start: start.value, end: end.value });
                    const response = await fetch(`${form.dataset.daysUrl}?${query}`);
                    const data = await response.json();
                    if (current !== request) return; // a newer date was picked meanwhile
                    days = data.days;
                } catch (err) {
                    console.error('Day count failed', err);
                }
            }
            render();
        };
        form.addEventListener('change', (event) => {
            if (event.target === start && start.value && (!end.value || end.value < start.value)) end.value = start.value;
            if (event.target === start || event.target === end) count(); else render();
        });
        render();
        count();
    });

    // Print button: data-print prints the current page.
    document.addEventListener('click', (event) => {
        if (event.target.closest('[data-print]')) window.print();
    });

    // Confirm before submitting any form marked with data-confirm.
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.dataset.confirm || form.dataset.confirmed === '1') return;
        event.preventDefault();
        Swal.fire({
            title: form.dataset.confirm,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'ยืนยัน',
            cancelButtonText: 'ยกเลิก',
            confirmButtonColor: accent,
        }).then((result) => {
            if (result.isConfirmed) {
                form.dataset.confirmed = '1';
                form.submit();
            }
        });
    });

    // Copy the value of data-copy. The clipboard API only exists on HTTPS and localhost.
    document.querySelectorAll('[data-copy]').forEach((button) => {
        button.addEventListener('click', async () => {
            const label = button.querySelector('span');
            try {
                await navigator.clipboard.writeText(button.dataset.copy);
                label.textContent = 'คัดลอกแล้ว';
            } catch {
                window.prompt('คัดลอกลิงก์', button.dataset.copy);
            }
        });
    });

    // Approve / reject with an optional or required remark.
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-decide]');
        if (!button) return;
        const decision = button.dataset.decide;
        const action = button.dataset.action;
        const isApprove = decision === 'approve';

        Swal.fire({
            title: isApprove ? 'ยืนยันการอนุมัติ' : 'ไม่อนุมัติคำขอ',
            input: 'textarea',
            inputLabel: isApprove ? 'หมายเหตุ (ถ้ามี)' : 'เหตุผล (จำเป็น)',
            inputAttributes: { maxlength: 500 },
            inputValidator: (value) => (!isApprove && !value.trim() ? 'กรุณาระบุเหตุผล' : null),
            showCancelButton: true,
            confirmButtonText: isApprove ? 'อนุมัติ' : 'ยืนยันไม่อนุมัติ',
            cancelButtonText: 'ยกเลิก',
            confirmButtonColor: isApprove ? accent : '#b3261e',
        }).then((result) => {
            if (result.isConfirmed) {
                postForm(action, { remark: result.value ?? '' });
            }
        });
    });
})();
