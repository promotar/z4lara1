(function () {
    const roots = document.querySelectorAll('[data-lms-courses-catalog]');

    if (!roots.length) {
        return;
    }

    const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, char => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;',
    }[char]));

    const toSlug = value => String(value || '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');

    const getParam = (params, key, fallback = '') => params.get(key) || fallback;

    const optionLabel = item => typeof item === 'string' ? item : item.label;

    const optionValue = item => typeof item === 'string' ? item : item.value;

    const selectedAttr = (value, selected) => String(value) === String(selected) ? ' selected' : '';

    const options = (items, allLabel, selected = '') => [
        `<option value="">${escapeHtml(allLabel)}</option>`,
        ...(items || []).map(item => {
            const value = optionValue(item);
            return `<option value="${escapeHtml(value)}"${selectedAttr(value, selected)}>${escapeHtml(optionLabel(item))}</option>`;
        }),
    ].join('');

    const sortLabels = {
        newest: 'Newest',
        latest: 'Newest',
        oldest: 'Oldest',
        title: 'Title',
        title_asc: 'Title',
        price_asc: 'Lowest Price',
        price_desc: 'Highest Price',
        popular: 'Most Popular',
        rating: 'Top Rated',
    };

    const rawOptions = (items, selected = '') => (items || []).map(item => {
        const value = optionValue(item);
        const label = sortLabels[value] || optionLabel(item);
        return `<option value="${escapeHtml(value)}"${selectedAttr(value, selected)}>${escapeHtml(label)}</option>`;
    }).join('');

    const categoryClass = course => {
        const source = course.category || (course.badges && course.badges[0]) || course.level || 'default';
        const slug = toSlug(source);

        if (slug.includes('project') || slug.includes('management')) {
            return 'purple';
        }
        if (slug.includes('sales') || slug.includes('marketing')) {
            return 'orange';
        }
        if (slug.includes('construction') || slug.includes('fine') || slug.includes('art')) {
            return 'green';
        }

        return 'blue';
    };

    const instructorInitial = course => escapeHtml(String(course.instructor_name || 'A').slice(0, 1).toUpperCase());

    const money = course => {
        const price = Number(course.price || 0);

        if (!price) {
            return 'Free';
        }

        return `${escapeHtml(course.price)} ${escapeHtml(course.currency || 'USD')}`;
    };

    const duration = course => {
        const lessons = Number(course.lessons || 0);
        const totalMinutes = Math.max(220, lessons ? lessons * 24 : 360);
        const hours = Math.floor(totalMinutes / 60);
        const minutes = totalMinutes % 60;

        return `${hours}h ${minutes ? `${minutes}m` : ''}`.trim();
    };

    const courseState = course => {
        const enrollment = course.enrollment || {};

        if (enrollment.is_enrolled) {
            return {
                label: enrollment.label || (enrollment.is_completed ? 'Completed' : 'In Progress'),
                className: enrollment.class_name || (enrollment.is_completed ? 'completed' : 'progress'),
                button: enrollment.action_label || (enrollment.is_completed ? 'Open Course Player' : 'Continue Learning'),
                progress: Number.isFinite(Number(enrollment.progress_percent)) ? Number(enrollment.progress_percent) : 0,
                url: enrollment.action_url || course.player_url || course.details_url || '#',
            };
        }

        return {
            label: enrollment.label || 'Not Enrolled',
            className: enrollment.class_name || 'neutral',
            button: enrollment.action_label || 'View Course',
            progress: null,
            url: enrollment.action_url || course.details_url || '#',
        };
    };

    const imageHtml = course => {
        if (course.image_url) {
            return `<img src="${escapeHtml(course.image_url)}" alt="${escapeHtml(course.title)}" loading="lazy">`;
        }

        return `<div class="ainpa-lms-image-fallback">${escapeHtml((course.title || 'Course').slice(0, 2))}</div>`;
    };

    const courseCard = course => {
        const state = courseState(course);
        const category = course.category || (course.badges && course.badges[0]) || 'Course';

        return `
            <article class="ainpa-lms-course-card">
                <a class="ainpa-lms-card-media" href="${escapeHtml(course.details_url || '#')}">
                    ${imageHtml(course)}
                </a>
                <div class="ainpa-lms-card-body">
                    <span class="ainpa-lms-category is-${categoryClass(course)}">${escapeHtml(category)}</span>
                    <h3><a href="${escapeHtml(course.details_url || '#')}">${escapeHtml(course.title)}</a></h3>
                    <div class="ainpa-lms-author">
                        <span class="ainpa-lms-avatar">${instructorInitial(course)}</span>
                        <span>By ${escapeHtml(course.instructor_name || 'Art INPA')}</span>
                    </div>
                    <div class="ainpa-lms-meta">
                        <span><i aria-hidden="true"></i>${escapeHtml(course.lessons || 0)} Lessons</span>
                        <span><i aria-hidden="true"></i>${escapeHtml(duration(course))}</span>
                        <span><i aria-hidden="true"></i>${escapeHtml(course.level || 'Beginner')}</span>
                    </div>
                    <div class="ainpa-lms-card-foot">
                        <div class="ainpa-lms-progress-wrap">
                            <span class="ainpa-lms-state is-${state.className}">${escapeHtml(state.label)}</span>
                            ${state.progress !== null ? `
                                <div class="ainpa-lms-progress-copy">${state.progress}% Complete</div>
                                <div class="ainpa-lms-progress-track"><span style="width:${state.progress}%"></span></div>
                            ` : ''}
                        </div>
                        <a class="ainpa-lms-card-action" href="${escapeHtml(state.url || course.details_url || '#')}">${escapeHtml(state.button)}</a>
                    </div>
                </div>
            </article>
        `;
    };

    const pagination = data => {
        const last = Number(data.last_page || 1);
        const current = Number(data.current_page || 1);
        const pages = [];
        const visibleLimit = Math.min(last, 4);

        for (let page = 1; page <= visibleLimit; page += 1) {
            pages.push(`<button type="button" data-page="${page}" class="${page === current ? 'is-active' : ''}">${page}</button>`);
        }

        if (last > 5) {
            pages.push('<span class="ainpa-lms-page-gap">...</span>');
            pages.push(`<button type="button" data-page="${last}" class="${last === current ? 'is-active' : ''}">${last}</button>`);
        }

        return `
            <nav class="ainpa-lms-pagination" aria-label="Courses pagination">
                <button type="button" data-page="${Math.max(1, current - 1)}" ${current <= 1 ? 'disabled' : ''}>
                    <span aria-hidden="true">‹</span> Previous
                </button>
                ${pages.join('')}
                <button type="button" data-page="${Math.min(last, current + 1)}" ${current >= last ? 'disabled' : ''}>
                    Next <span aria-hidden="true">›</span>
                </button>
            </nav>
        `;
    };

    const activeFilters = (data, params) => {
        const chips = [];
        const search = getParam(params, 'search');
        const category = getParam(params, 'category');
        const level = getParam(params, 'level');

        if (search) {
            chips.push(`<button type="button" data-clear-filter="search">${escapeHtml(search)} <span aria-hidden="true">x</span></button>`);
        }
        if (category) {
            chips.push(`<button type="button" data-clear-filter="category">${escapeHtml(category)} <span aria-hidden="true">x</span></button>`);
        }
        if (level) {
            chips.push(`<button type="button" data-clear-filter="level">${escapeHtml(level)} <span aria-hidden="true">x</span></button>`);
        }

        return `
            <div class="ainpa-lms-active-filters">
                <strong>${escapeHtml(data.pagination.total || 0)} courses found</strong>
                ${chips.join('')}
                ${chips.length ? '<button type="button" class="ainpa-lms-clear" data-clear-all>Clear All</button>' : ''}
            </div>
        `;
    };

    const template = (data, params) => {
        const filters = data.filters || {};
        const search = getParam(params, 'search');
        const category = getParam(params, 'category');
        const level = getParam(params, 'level');
        const sort = getParam(params, 'sort', 'newest');

        return `
            <div class="ainpa-lms-shell">
                <header class="ainpa-lms-page-head">
                    <div class="ainpa-lms-breadcrumb">
                        <a href="/">Home</a>
                        <span>/</span>
                        <span>Courses</span>
                    </div>
                    <h1>Explore Our Courses</h1>
                    <p>Discover practical courses designed to help you build new skills and achieve your learning goals.</p>
                </header>

                <form class="ainpa-lms-filter-panel" data-lms-filter-form>
                    <label class="ainpa-lms-search-field">
                        <span aria-hidden="true"></span>
                        <input type="search" name="search" value="${escapeHtml(search)}" placeholder="Search courses by title, instructor, or topic..." data-filter-search>
                    </label>
                    <label>
                        <span>Category</span>
                        <select name="category" data-filter-field>${options(filters.categories, 'All Categories', category)}</select>
                    </label>
                    <label>
                        <span>Level</span>
                        <select name="level" data-filter-field>${options(filters.levels, 'All Levels', level)}</select>
                    </label>
                    <label>
                        <span>Sort by</span>
                        <select name="sort" data-filter-field>${rawOptions(filters.sorts, sort)}</select>
                    </label>
                </form>

                ${activeFilters(data, params)}

                <section class="ainpa-lms-grid" aria-label="Courses">
                    ${(data.courses || []).length ? data.courses.map(courseCard).join('') : '<div class="ainpa-lms-empty">No courses match the current filters.</div>'}
                </section>

                ${pagination(data.pagination || {})}
            </div>
        `;
    };

    const paramsFromRoot = root => {
        const params = new URLSearchParams();

        root.querySelectorAll('[data-filter-field]').forEach(input => {
            if (!input.value) {
                return;
            }

            params.set(input.name, input.value);
        });

        const search = root.querySelector('[data-filter-search]');
        if (search && search.value.trim()) {
            params.set('search', search.value.trim());
        }

        params.set('per_page', root.dataset.perPage || '6');

        return params;
    };

    const normalizeParams = (root, incomingParams) => {
        const params = new URLSearchParams(incomingParams || '');

        if (!params.has('per_page')) {
            params.set('per_page', root.dataset.perPage || '6');
        }

        return params;
    };

    const load = async (root, incomingParams) => {
        const endpoint = root.dataset.endpoint || '/lms/courses/catalog';
        const params = normalizeParams(root, incomingParams || paramsFromRoot(root));
        root.__lmsParams = params;
        root.classList.add('is-loading');
        root.dir = 'ltr';

        try {
            const response = await fetch(`${endpoint}?${params.toString()}`, {
                headers: { Accept: 'application/json' },
            });
            const payload = await response.json();

            if (!payload.ok) {
                throw new Error(payload.error || 'Failed to load LMS courses');
            }

            root.innerHTML = template(payload.data, params);
            bind(root);
        } catch (error) {
            root.innerHTML = `<div class="ainpa-lms-error">Could not load courses. ${escapeHtml(error.message)}</div>`;
        } finally {
            root.classList.remove('is-loading');
        }
    };

    const bind = root => {
        let timer = null;

        const form = root.querySelector('[data-lms-filter-form]');
        if (form) {
            form.addEventListener('submit', event => {
                event.preventDefault();
                load(root);
            });
        }

        root.querySelectorAll('[data-filter-field]').forEach(input => {
            input.addEventListener('change', () => {
                const params = paramsFromRoot(root);
                params.delete('page');
                load(root, params);
            });
        });

        root.querySelectorAll('[data-page]').forEach(button => {
            button.addEventListener('click', () => {
                const params = paramsFromRoot(root);
                params.set('page', button.dataset.page || '1');
                load(root, params);
            });
        });

        const search = root.querySelector('[data-filter-search]');
        if (search) {
            search.addEventListener('input', () => {
                window.clearTimeout(timer);
                timer = window.setTimeout(() => {
                    const params = paramsFromRoot(root);
                    params.delete('page');
                    load(root, params);
                }, 350);
            });
        }

        root.querySelectorAll('[data-clear-filter]').forEach(button => {
            button.addEventListener('click', () => {
                const params = normalizeParams(root, root.__lmsParams || '');
                params.delete(button.dataset.clearFilter);
                params.delete('page');
                load(root, params);
            });
        });

        const clearAll = root.querySelector('[data-clear-all]');
        if (clearAll) {
            clearAll.addEventListener('click', () => {
                const params = new URLSearchParams();
                params.set('per_page', root.dataset.perPage || '6');
                load(root, params);
            });
        }
    };

    roots.forEach(root => load(root, new URLSearchParams({ per_page: root.dataset.perPage || '6' })));
})();
