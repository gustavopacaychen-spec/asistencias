document.addEventListener('DOMContentLoaded', () => {
    const sidebar = document.getElementById('sidebar');
    const themeToggle = document.querySelector('[data-theme-toggle]');
    const academicCatalog = window.PREU_ACADEMIC_CATALOG || {};
    const academicLevels = academicCatalog.levels || {};
    const sectionNames = academicCatalog.sections || [];
    const levelNames = Object.keys(academicLevels);

    const applyVisibility = (element) => {
        element.hidden = element.dataset.searchHidden === '1' || element.dataset.academicHidden === '1';
    };

    const setVisibilityFlag = (element, flag, hidden) => {
        element.dataset[flag] = hidden ? '1' : '0';
        applyVisibility(element);
    };

    const fillSelect = (select, options, selectedValue, placeholder = 'Seleccione') => {
        if (!select) return;

        const selected = selectedValue || '';
        select.replaceChildren();

        const placeholderOption = document.createElement('option');
        placeholderOption.value = '';
        placeholderOption.textContent = placeholder;
        select.appendChild(placeholderOption);

        options.forEach((value) => {
            const option = document.createElement('option');
            option.value = value;
            option.textContent = value;
            option.selected = value === selected;
            select.appendChild(option);
        });

        if (selected && !options.includes(selected)) {
            const option = document.createElement('option');
            option.value = selected;
            option.textContent = selected;
            option.selected = true;
            select.appendChild(option);
        }
    };

    const getLevel = (levelName) => academicLevels[levelName] || null;
    const getCareers = (levelName) => Object.keys(getLevel(levelName)?.careers || {});
    const getGrades = (levelName) => getLevel(levelName)?.grades || [];
    const getCourses = (levelName, careerName = '') => {
        const level = getLevel(levelName);
        if (!level) return [];
        if (Array.isArray(level.courses)) return level.courses;
        return careerName ? (level.careers?.[careerName] || []) : [];
    };

    const setFieldVisible = (wrapper, visible) => {
        if (!wrapper) return;
        wrapper.classList.toggle('d-none', !visible);
    };

    const syncThemeToggle = () => {
        if (!themeToggle) return;
        const isDark = document.documentElement.dataset.theme === 'dark';
        const icon = themeToggle.querySelector('i');
        const label = themeToggle.querySelector('span');

        icon?.classList.toggle('fa-moon', !isDark);
        icon?.classList.toggle('fa-sun', isDark);
        if (label) {
            label.textContent = isDark ? 'Claro' : 'Oscuro';
        }
        themeToggle.setAttribute('aria-pressed', isDark ? 'true' : 'false');
    };

    themeToggle?.addEventListener('click', () => {
        const isDark = document.documentElement.dataset.theme === 'dark';
        if (isDark) {
            delete document.documentElement.dataset.theme;
            try {
                localStorage.setItem('preu-theme', 'light');
            } catch (error) {}
        } else {
            document.documentElement.dataset.theme = 'dark';
            try {
                localStorage.setItem('preu-theme', 'dark');
            } catch (error) {}
        }
        syncThemeToggle();
    });

    syncThemeToggle();

    const initAcademicForm = (container) => {
        const levelSelect = container.querySelector('[data-academic-level]');
        const gradeSelect = container.querySelector('[data-academic-grade]');
        const careerSelect = container.querySelector('[data-academic-career]');
        const courseSelect = container.querySelector('[data-academic-course]');
        const gradeWrap = container.querySelector('[data-academic-grade-wrap]');
        const careerWrap = container.querySelector('[data-academic-career-wrap]');
        const selected = {
            level: container.dataset.selectedLevel || '',
            grade: container.dataset.selectedGrade || '',
            career: container.dataset.selectedCareer || '',
            course: container.dataset.selectedCourse || ''
        };

        if (!levelSelect || levelNames.length === 0) return;

        fillSelect(levelSelect, levelNames, levelSelect.value || selected.level || levelNames[0], 'Seleccione nivel');

        const sync = (preserveSelection = true) => {
            const levelName = levelSelect.value || selected.level || levelNames[0];
            const careers = getCareers(levelName);
            const isDiversified = careers.length > 0;

            if (gradeSelect) {
                const grades = getGrades(levelName);
                setFieldVisible(gradeWrap, true);
                gradeSelect.disabled = grades.length === 0;
                gradeSelect.required = grades.length > 0;
                fillSelect(
                    gradeSelect,
                    grades,
                    preserveSelection ? (gradeSelect.value || selected.grade) : '',
                    'Seleccione grado'
                );
            }

            if (careerSelect) {
                setFieldVisible(careerWrap, isDiversified);
                careerSelect.disabled = !isDiversified;
                careerSelect.required = isDiversified;
                fillSelect(
                    careerSelect,
                    isDiversified ? careers : [],
                    preserveSelection ? (careerSelect.value || selected.career) : '',
                    'Seleccione carrera'
                );
            }

            if (courseSelect) {
                const careerName = careerSelect && !careerSelect.disabled ? careerSelect.value : '';
                const courses = getCourses(levelName, careerName);
                const needsCareer = isDiversified && careerName === '';
                courseSelect.disabled = courses.length === 0 || needsCareer;
                fillSelect(
                    courseSelect,
                    courses,
                    preserveSelection ? (courseSelect.value || selected.course) : '',
                    needsCareer ? 'Seleccione carrera' : 'Seleccione curso'
                );
            }
        };

        levelSelect.addEventListener('change', () => {
            selected.grade = '';
            selected.career = '';
            selected.course = '';
            sync(false);
        });
        careerSelect?.addEventListener('change', () => {
            selected.course = '';
            if (courseSelect) {
                courseSelect.value = '';
            }
            sync(true);
        });
        sync(true);
    };

    const initAcademicFilter = (panel) => {
        const target = document.querySelector(panel.dataset.target || '');
        if (!target || levelNames.length === 0) return;

        const items = Array.from(target.querySelectorAll('[data-academic-row], [data-academic-card]'));
        const emptyRow = target.querySelector('[data-academic-empty-row]');
        const emptyState = panel.dataset.empty ? document.querySelector(panel.dataset.empty) : null;
        const counter = panel.dataset.counter ? document.querySelector(panel.dataset.counter) : null;
        const route = panel.dataset.route ? document.querySelector(panel.dataset.route) : null;
        const defaultRoute = route?.textContent?.trim() || 'Todos los cursos';
        const requireComplete = panel.dataset.requireComplete === 'true';
        const initialMessage = panel.dataset.initialMessage || 'Completa los filtros para ver resultados.';
        const emptyMessage = panel.dataset.emptyMessage || emptyState?.textContent?.trim() || 'No hay cursos para los filtros seleccionados.';
        const levelSelect = panel.querySelector('[data-academic-filter-level]');
        const gradeSelect = panel.querySelector('[data-academic-filter-grade]');
        const careerSelect = panel.querySelector('[data-academic-filter-career]');
        const sectionSelect = panel.querySelector('[data-academic-filter-section]');
        const courseSelect = panel.querySelector('[data-academic-filter-course]');
        const statusSelect = panel.querySelector('[data-academic-filter-status]');
        const cycleSelect = panel.querySelector('[data-academic-filter-cycle]');
        const gradeWrap = panel.querySelector('[data-academic-filter-grade-wrap]');
        const careerWrap = panel.querySelector('[data-academic-filter-career-wrap]');
        const clearButton = panel.querySelector('[data-academic-filter-clear]');
        const searchButton = panel.querySelector('[data-academic-filter-search]');
        const searchInput = document.querySelector(`[data-table-search="${panel.dataset.target}"]`);
        const manualSubmit = panel.dataset.manualSubmit === 'true';

        fillSelect(levelSelect, levelNames, '', requireComplete ? 'Seleccione nivel' : 'Todos');

        const syncOptions = () => {
            const levelName = levelSelect?.value || '';
            const careers = getCareers(levelName);
            const isDiversified = careers.length > 0;

            if (!levelName) {
                setFieldVisible(gradeWrap, true);
                setFieldVisible(careerWrap, false);
                fillSelect(gradeSelect, [], '', 'Seleccione nivel');
                fillSelect(careerSelect, [], '', 'Seleccione nivel');
                fillSelect(sectionSelect, [], '', 'Seleccione nivel');
                fillSelect(courseSelect, [], '', 'Seleccione nivel');
                if (gradeSelect) gradeSelect.disabled = true;
                if (careerSelect) careerSelect.disabled = true;
                if (sectionSelect) sectionSelect.disabled = true;
                if (courseSelect) courseSelect.disabled = true;
                return;
            }

            if (gradeSelect) {
                setFieldVisible(gradeWrap, true);
                gradeSelect.disabled = getGrades(levelName).length === 0;
                fillSelect(
                    gradeSelect,
                    getGrades(levelName),
                    gradeSelect.value,
                    requireComplete ? 'Seleccione grado' : 'Todos'
                );
            }

            if (careerSelect) {
                setFieldVisible(careerWrap, isDiversified);
                careerSelect.disabled = !isDiversified;
                fillSelect(
                    careerSelect,
                    isDiversified ? careers : [],
                    careerSelect.value,
                    requireComplete ? 'Seleccione carrera' : 'Todas'
                );
            }

            if (sectionSelect) {
                sectionSelect.disabled = sectionNames.length === 0;
                fillSelect(
                    sectionSelect,
                    sectionNames,
                    sectionSelect.value,
                    requireComplete ? 'Seleccione seccion' : 'Todas'
                );
            }

            const careerName = careerSelect && !careerSelect.disabled ? careerSelect.value : '';
            const needsCareer = isDiversified && careerName === '';
            const courses = needsCareer ? [] : getCourses(levelName, careerName);
            if (courseSelect) {
                courseSelect.disabled = courses.length === 0;
                fillSelect(
                    courseSelect,
                    courses,
                    courseSelect.value,
                    needsCareer ? 'Seleccione carrera' : (requireComplete ? 'Seleccione curso' : 'Todos')
                );
            }
        };

        const applyFilters = () => {
            const values = {
                level: levelSelect?.value || '',
                grade: gradeSelect && !gradeSelect.disabled ? gradeSelect.value : '',
                career: careerSelect && !careerSelect.disabled ? careerSelect.value : '',
                section: sectionSelect && !sectionSelect.disabled ? sectionSelect.value : '',
                course: courseSelect && !courseSelect.disabled ? courseSelect.value : '',
                status: statusSelect?.value || '',
                cycle: cycleSelect?.value || ''
            };
            const selectedLevel = getLevel(values.level);
            const requiresCareer = Object.keys(selectedLevel?.careers || {}).length > 0;
            const requiresSection = Boolean(sectionSelect);
            const routeComplete = !requireComplete
                || (values.level !== ''
                    && values.course !== ''
                    && (!requiresSection || values.section !== '')
                    && values.grade !== ''
                    && (!requiresCareer || values.career !== ''));

            let visibleCount = 0;
            items.forEach((item) => {
                const matches = routeComplete && Object.entries(values).every(([key, value]) => {
                    return value === '' || (item.dataset[key] || '') === value;
                });
                setVisibilityFlag(item, 'academicHidden', !matches);
                if (matches) visibleCount++;
            });

            if (emptyRow) {
                emptyRow.hidden = visibleCount > 0 || items.length === 0;
            }

            if (emptyState) {
                emptyState.textContent = routeComplete ? emptyMessage : initialMessage;
                emptyState.hidden = visibleCount > 0 || items.length === 0;
            }

            if (counter) {
                counter.textContent = `${visibleCount} ${visibleCount === 1 ? 'curso' : 'cursos'}`;
            }

            if (route) {
                const routeParts = [values.cycle, values.level, values.career, values.grade, values.section, values.course].filter(Boolean);
                route.textContent = routeComplete && routeParts.length ? routeParts.join(' / ') : defaultRoute;
            }
        };

        [levelSelect, gradeSelect, careerSelect, sectionSelect, courseSelect, statusSelect, cycleSelect].forEach((select) => {
            select?.addEventListener('change', () => {
                if (select === levelSelect) {
                    if (gradeSelect) gradeSelect.value = '';
                    if (careerSelect) careerSelect.value = '';
                    if (sectionSelect) sectionSelect.value = '';
                    if (courseSelect) courseSelect.value = '';
                }
                if (select === careerSelect && courseSelect) {
                    courseSelect.value = '';
                }
                syncOptions();
                if (!manualSubmit) {
                    applyFilters();
                }
            });
        });

        const submitFilters = () => {
            syncOptions();
            applyFilters();
            if (searchButton) {
                searchButton.classList.add('is-filtered');
                window.setTimeout(() => searchButton.classList.remove('is-filtered'), 650);
            }
        };

        searchButton?.addEventListener('click', (event) => {
            event.preventDefault();
            submitFilters();
        });

        panel.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                submitFilters();
            }
        });

        clearButton?.addEventListener('click', () => {
            [levelSelect, gradeSelect, careerSelect, sectionSelect, courseSelect, statusSelect, cycleSelect].forEach((select) => {
                if (select) select.value = '';
            });
            if (searchInput) {
                searchInput.value = '';
                items.forEach((item) => setVisibilityFlag(item, 'searchHidden', false));
            }
            syncOptions();
            applyFilters();
        });

        syncOptions();
        applyFilters();
    };

    document.querySelectorAll('[data-sidebar-toggle]').forEach((button) => {
        button.addEventListener('click', () => sidebar?.classList.toggle('show'));
    });

    document.querySelectorAll('.needs-validation').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!form.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
            }
            form.classList.add('was-validated');
        });
    });

    document.querySelectorAll('[data-confirm-delete]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            Swal.fire({
                title: 'Confirmar eliminacion',
                text: form.dataset.confirmDelete || 'Esta accion no se puede deshacer.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Si, eliminar',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#dc2626'
            }).then((result) => {
                if (result.isConfirmed) {
                    form.submit();
                }
            });
        });
    });

    document.querySelectorAll('[data-confirm-course-delete]').forEach((button) => {
        button.addEventListener('click', (event) => {
            event.preventDefault();
            const form = button.closest('form');
            if (!form) return;

            Swal.fire({
                title: 'Eliminar curso',
                text: button.dataset.confirmCourseDelete || 'Esta accion no se puede deshacer.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Si, eliminar',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#dc2626'
            }).then((result) => {
                if (!result.isConfirmed) return;

                const actionInput = form.querySelector('input[name="action"]');
                if (actionInput) {
                    actionInput.value = button.value || 'delete';
                }
                form.submit();
            });
        });
    });

    document.querySelectorAll('[data-table-search]').forEach((input) => {
        const target = document.querySelector(input.dataset.tableSearch);
        if (!target) return;

        input.addEventListener('input', () => {
            const query = input.value.toLowerCase().trim();
            target.querySelectorAll('tbody tr').forEach((row) => {
                if (row.hasAttribute('data-academic-empty-row')) return;
                setVisibilityFlag(row, 'searchHidden', !row.innerText.toLowerCase().includes(query));
            });
        });
    });

    document.querySelectorAll('[data-password-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            const input = document.querySelector(button.dataset.passwordToggle);
            if (!input) return;
            input.type = input.type === 'password' ? 'text' : 'password';
            button.querySelector('i')?.classList.toggle('fa-eye-slash');
        });
    });

    document.querySelectorAll('[data-academic-form]').forEach(initAcademicForm);
    document.querySelectorAll('[data-academic-filter-panel]').forEach(initAcademicFilter);

    if (window.DataTable) {
        const escapeRegex = (value) => value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

        document.querySelectorAll('[data-datatable]').forEach((table) => {
            table.preuDataTable = new DataTable(table, {
                language: {
                    search: 'Buscar:',
                    lengthMenu: 'Mostrar _MENU_ registros',
                    info: 'Mostrando _START_ a _END_ de _TOTAL_ registros',
                    infoEmpty: 'Sin registros',
                    zeroRecords: 'No se encontraron resultados',
                    emptyTable: 'Sin datos disponibles',
                    paginate: {
                        first: 'Primero',
                        last: 'Ultimo',
                        next: 'Siguiente',
                        previous: 'Anterior'
                    }
                },
                pageLength: 10,
                responsive: true
            });
        });

        document.querySelectorAll('[data-datatable-filter]').forEach((select) => {
            const table = document.querySelector(select.dataset.datatableFilter || '');
            const columnIndex = Number(select.dataset.datatableColumn || -1);
            if (!table?.preuDataTable || columnIndex < 0) return;

            select.addEventListener('change', () => {
                const value = select.value;
                table.preuDataTable
                    .column(columnIndex)
                    .search(value ? `^${escapeRegex(value)}$` : '', true, false)
                    .draw();
            });
        });

        document.querySelectorAll('[data-datatable-clear]').forEach((button) => {
            const table = document.querySelector(button.dataset.datatableClear || '');
            if (!table?.preuDataTable) return;

            button.addEventListener('click', () => {
                document.querySelectorAll('[data-datatable-filter]').forEach((select) => {
                    if (select.dataset.datatableFilter === button.dataset.datatableClear) {
                        select.value = '';
                    }
                });
                table.preuDataTable.search('').columns().search('').draw();
            });
        });
    }

    const gradeTimers = new WeakMap();
    const gradeStatusClass = (average) => {
        if (average === null || Number.isNaN(average)) return 'muted';
        return average >= 60 ? 'success' : 'danger';
    };
    const gradeStatusText = (average) => {
        if (average === null || Number.isNaN(average)) return 'Pendiente';
        return average >= 60 ? 'Aprobado' : 'Reprobado';
    };
    const updateGradeRow = (row) => {
        const inputs = Array.from(row.querySelectorAll('[data-grade-input]'));
        const grades = inputs
            .map((input) => input.value.trim() === '' ? null : Number(input.value))
            .filter((value) => value !== null && !Number.isNaN(value));
        const average = grades.length
            ? grades.reduce((total, value) => total + value, 0) / grades.length
            : null;
        const averageTarget = row.querySelector('[data-grade-average]');
        const statusTarget = row.querySelector('[data-grade-status]');

        if (averageTarget) {
            averageTarget.textContent = average === null ? 'Pendiente' : average.toFixed(2);
        }

        if (statusTarget) {
            statusTarget.textContent = gradeStatusText(average);
            statusTarget.className = `status-pill ${gradeStatusClass(average)}`;
        }
    };
    const saveGradeInput = async (input) => {
        const form = input.closest('[data-grade-matrix]');
        const url = form?.dataset.gradeSaveUrl;
        const row = input.closest('[data-grade-row]');
        if (!form || !url || !row) return;

        const value = input.value.trim();
        if (value !== '') {
            const numericValue = Number(value);
            if (Number.isNaN(numericValue) || numericValue < 0 || numericValue > 100) {
                input.classList.add('is-invalid');
                return;
            }
        }

        const payload = new FormData();
        payload.append('csrf_token', form.querySelector('[name="csrf_token"]')?.value || '');
        payload.append('curso_id', form.querySelector('[name="curso_id"]')?.value || '');
        payload.append('estudiante_id', input.dataset.studentId || '');
        payload.append('unidad', input.dataset.unit || '');
        payload.append('nota', value);
        payload.append('fecha', form.querySelector('[name="fecha"]')?.value || '');

        input.classList.remove('is-invalid', 'is-valid');
        input.dataset.saving = '1';

        try {
            const response = await fetch(url, {
                method: 'POST',
                body: payload,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });
            const data = await response.json();

            if (!response.ok || !data.ok) {
                throw new Error(data.message || 'No se pudo guardar la nota.');
            }

            const averageTarget = row.querySelector('[data-grade-average]');
            const statusTarget = row.querySelector('[data-grade-status]');
            if (averageTarget) averageTarget.textContent = data.promedio_texto || 'Pendiente';
            if (statusTarget) {
                statusTarget.textContent = data.estado || 'Pendiente';
                statusTarget.className = `status-pill ${data.estado_clase || 'muted'}`;
            }

            input.classList.add('is-valid');
            window.setTimeout(() => input.classList.remove('is-valid'), 900);
        } catch (error) {
            input.classList.add('is-invalid');
            if (window.Swal) {
                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    icon: 'error',
                    title: error.message,
                    showConfirmButton: false,
                    timer: 2600
                });
            }
        } finally {
            delete input.dataset.saving;
        }
    };

    document.querySelectorAll('[data-grade-input]').forEach((input) => {
        input.addEventListener('input', () => {
            const row = input.closest('[data-grade-row]');
            if (row) updateGradeRow(row);

            window.clearTimeout(gradeTimers.get(input));
            gradeTimers.set(input, window.setTimeout(() => saveGradeInput(input), 750));
        });

        input.addEventListener('change', () => {
            window.clearTimeout(gradeTimers.get(input));
            saveGradeInput(input);
        });
    });
});
