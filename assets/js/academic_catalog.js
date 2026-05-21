document.addEventListener('DOMContentLoaded', function () {
    const tables = [
        { selector: '#levelsTable', config: { pageLength: 15 } },
        { selector: '#gradesTable', config: { pageLength: 15 } },
        { selector: '#careersTable', config: { pageLength: 15 } },
        { selector: '#sectionsTable', config: { pageLength: 15 } },
        { selector: '#subjectsTable', config: { pageLength: 15 } }
    ];

    tables.forEach(function (table) {
        const el = document.querySelector(table.selector);
        if (!el) return;
        if (window.jQuery && window.jQuery.fn && window.jQuery.fn.DataTable) {
            try {
                window.jQuery(table.selector).DataTable({
                    responsive: true,
                    pageLength: table.config.pageLength,
                    lengthChange: false,
                    searching: true,
                    ordering: true,
                    info: false,
                    language: {
                        search: '<i class="fa-solid fa-magnifying-glass"></i>',
                        paginate: { 
                            next: '<i class="fa-solid fa-chevron-right"></i>', 
                            previous: '<i class="fa-solid fa-chevron-left"></i>' 
                        },
                        emptyTable: 'No hay registros disponibles'
                    },
                    dom: '<"d-flex justify-content-between align-items-center mb-3"f>t<"d-flex justify-content-between align-items-center mt-3"lp>'
                });
            } catch (e) {
                console.error('DataTables initialization failed:', e);
            }
        }
    });

    // Mejorar experiencia de pestañas: cerrar formularios colapsados al cambiar
    const tabEl = document.getElementById('academicTabs');
    if (tabEl) {
        tabEl.addEventListener('shown.bs.tab', function (e) {
            // Cerrar todos los formularios colapsados
            const collapses = document.querySelectorAll('.collapse.show');
            collapses.forEach(function (c) {
                try {
                    if (window.bootstrap && window.bootstrap.Collapse) {
                        new window.bootstrap.Collapse(c, { toggle: false }).hide();
                    }
                } catch (err) {}
            });
        });
    }

    // Mejorar botones de toggle: añadir feedback visual
    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (form.querySelector('input[name="action"]') && form.querySelector('input[name="action"]').value === 'toggle') {
            const btn = form.querySelector('button[type="submit"]');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';
            }
        }
    }, true);
});
