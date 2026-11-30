{{-- Atajos y estados de la hoja de asistencia. #559 --}}
<script>
    (() => {
        const previous = @json($previousPayload);
        const statusSelects = Array.from(document.querySelectorAll('.attendance-status'));
        const notesInputs = Array.from(document.querySelectorAll('.attendance-notes'));
        const copyLastButton = document.getElementById('btn-copy-last');
        const searchInput = document.getElementById('attendance-search');
        const rows = Array.from(document.querySelectorAll('.attendance-row'));
        const toggleButtons = Array.from(document.querySelectorAll('.attendance-toggle'));
        let activeEnrollmentId = null;

        const syncRowState = (select) => {
            const row = select.closest('.attendance-row');
            if (!row) {
                return;
            }

            row.classList.remove('attendance-row--present', 'attendance-row--absent', 'attendance-row--late', 'attendance-row--justified');
            row.classList.add(`attendance-row--${select.value}`);

            const buttons = row.querySelectorAll('.attendance-toggle');
            buttons.forEach((button) => {
                button.classList.toggle('is-active', button.dataset.statusValue === select.value);
            });
        };

        const setStatus = (enrollmentId, status) => {
            const select = document.querySelector(`.attendance-status[data-enrollment-id="${enrollmentId}"]`);
            if (!select) {
                return;
            }

            select.value = status;
            syncRowState(select);
        };

        statusSelects.forEach((select) => {
            syncRowState(select);

            select.addEventListener('change', () => {
                syncRowState(select);
            });
        });

        toggleButtons.forEach((button) => {
            button.addEventListener('click', () => {
                const enrollmentId = button.dataset.statusTarget;
                const status = button.dataset.statusValue;
                activeEnrollmentId = enrollmentId;
                setStatus(enrollmentId, status);
            });
        });

        rows.forEach((row) => {
            row.addEventListener('click', (event) => {
                if (event.target.closest('input, select, button')) {
                    return;
                }

                const select = row.querySelector('.attendance-status');
                activeEnrollmentId = select?.dataset.enrollmentId || null;
                row.classList.add('is-focused');
                rows.filter((item) => item !== row).forEach((item) => item.classList.remove('is-focused'));
            });
        });

        document.querySelectorAll('[data-bulk-status]').forEach((button) => {
            button.addEventListener('click', () => {
                const status = button.dataset.bulkStatus;
                statusSelects.forEach((select) => {
                    select.value = status;
                    syncRowState(select);
                });
            });
        });

        if (copyLastButton) {
            copyLastButton.addEventListener('click', () => {
                statusSelects.forEach((select) => {
                    const enrollmentId = String(select.dataset.enrollmentId || '');
                    const entry = previous[enrollmentId];
                    if (entry && entry.status) {
                        select.value = entry.status;
                        syncRowState(select);
                    }
                });

                notesInputs.forEach((input) => {
                    const enrollmentId = String(input.dataset.enrollmentId || '');
                    const entry = previous[enrollmentId];
                    input.value = entry && typeof entry.notes === 'string' ? entry.notes : '';
                });
            });
        }

        if (searchInput) {
            searchInput.addEventListener('input', () => {
                const term = searchInput.value.trim().toLowerCase();
                rows.forEach((row) => {
                    const name = row.dataset.studentName || '';
                    row.classList.toggle('is-hidden', term !== '' && !name.includes(term));
                });
            });
        }

        document.addEventListener('keydown', (event) => {
            if (!activeEnrollmentId) {
                return;
            }

            const target = event.target;
            if (target && ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName)) {
                return;
            }

            const map = {
                p: 'present',
                a: 'absent',
                t: 'late',
                j: 'justified',
            };

            const status = map[event.key.toLowerCase()];
            if (!status) {
                return;
            }

            event.preventDefault();
            setStatus(activeEnrollmentId, status);
        });
    })();
</script>
