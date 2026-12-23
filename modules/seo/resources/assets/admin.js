(function () {
    'use strict';

    function initFilters() {
        var form = document.querySelector('[data-ana-filter-form]');
        if (!form) {
            return;
        }

        var fromInput = form.querySelector('input[name="from"]');
        var toInput = form.querySelector('input[name="to"]');
        var submitting = false;

        function submitForm() {
            if (submitting) {
                return;
            }
            submitting = true;
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                form.submit();
            }
        }

        var daysSelect = form.querySelector('select[name="days"]');
        if (daysSelect) {
            daysSelect.addEventListener('change', function () {
                // Choosing a preset period must override any previous custom dates.
                if (fromInput) {
                    fromInput.value = '';
                }
                if (toInput) {
                    toInput.value = '';
                }
                submitForm();
            });
        }

        form.querySelectorAll('select[name="interval"], select[name="type"]').forEach(function (select) {
            select.addEventListener('change', submitForm);
        });

        if (fromInput) {
            fromInput.addEventListener('change', function () {
                if (toInput && (toInput.value !== '' || fromInput.value === '')) {
                    submitForm();
                }
            });
        }

        if (toInput) {
            toInput.addEventListener('change', function () {
                if (toInput.value !== '' || (fromInput && fromInput.value !== '')) {
                    submitForm();
                }
            });
        }
    }

    function init() {
        initFilters();

        var configEl = document.getElementById('ana-chart-config');
        var wrap = document.querySelector('[data-ana-chart]');
        if (!configEl || !wrap) {
            return;
        }

        var config;
        try {
            config = JSON.parse(configEl.textContent || '{}');
        } catch (e) {
            return;
        }

        var svg = wrap.querySelector('.ana-chart-svg');
        var tooltip = wrap.querySelector('[data-ana-chart-tooltip]');
        var form = document.querySelector('[data-ana-metric-form]');
        if (!svg) {
            return;
        }

        var data = Array.isArray(config.data) ? config.data : [];
        var metrics = config.metrics && typeof config.metrics === 'object' ? config.metrics : {};
        var metricKeys = Object.keys(metrics);
        var noDataLabel = config.noData || 'No data';
        var noMetricsLabel = config.noMetrics || 'Select a metric';

        var NS = 'http://www.w3.org/2000/svg';

        var state = {
            selected: [],
            maxY: 1,
            step: 1,
            W: 960,
            H: 340,
            padL: 54,
            padR: 22,
            padT: 18,
            padB: 46,
            plotW: 816,
            plotH: 276,
            xFor: null,
            yFor: null,
            hoverGroup: null,
            hoverIndex: -1
        };

        function el(tag, attrs, text) {
            var node = document.createElementNS(NS, tag);
            if (attrs) {
                Object.keys(attrs).forEach(function (key) {
                    node.setAttribute(key, String(attrs[key]));
                });
            }
            if (text !== undefined && text !== null) {
                node.textContent = String(text);
            }
            return node;
        }

        function clearNode(node) {
            while (node.firstChild) {
                node.removeChild(node.firstChild);
            }
        }

        function num(value) {
            var n = Number(value);
            return isFinite(n) && n > 0 ? n : 0;
        }

        function fmt(value) {
            try {
                return Number(value || 0).toLocaleString();
            } catch (e) {
                return String(value || 0);
            }
        }

        function scaleFor(max) {
            if (!isFinite(max) || max <= 0) {
                return { max: 1, step: 1 };
            }
            if (max <= 4) {
                return { max: Math.max(1, Math.ceil(max)), step: 1 };
            }
            var rawStep = max / 4;
            var mag = Math.pow(10, Math.floor(Math.log(rawStep) / Math.LN10));
            var norm = rawStep / mag;
            var step;
            if (norm <= 1) {
                step = mag;
            } else if (norm <= 2) {
                step = 2 * mag;
            } else if (norm <= 2.5) {
                step = 2.5 * mag;
            } else if (norm <= 5) {
                step = 5 * mag;
            } else {
                step = 10 * mag;
            }
            step = step >= 1 ? Math.ceil(step) : 1;
            var maxY = Math.ceil(max / step) * step;
            return { max: maxY, step: step };
        }

        function selectedFromForm() {
            if (!form) {
                return Array.isArray(config.selected) ? config.selected.slice() : [];
            }
            var selected = [];
            metricKeys.forEach(function (key) {
                var input = form.querySelector('[data-ana-metric][value="' + key + '"]');
                if (input && input.checked) {
                    selected.push(key);
                }
            });
            return selected;
        }

        function smoothPath(points) {
            if (!points.length) {
                return '';
            }
            if (points.length === 1) {
                return 'M' + points[0][0] + ' ' + points[0][1];
            }
            var d = 'M' + points[0][0].toFixed(2) + ' ' + points[0][1].toFixed(2);
            var topLimit = state.padT;
            var bottomLimit = state.padT + state.plotH;
            var clamp = function (value) {
                return Math.max(topLimit, Math.min(bottomLimit, value));
            };
            for (var i = 0; i < points.length - 1; i++) {
                var p0 = points[i - 1] || points[i];
                var p1 = points[i];
                var p2 = points[i + 1];
                var p3 = points[i + 2] || p2;
                var cp1x = p1[0] + (p2[0] - p0[0]) / 6;
                var cp1y = clamp(p1[1] + (p2[1] - p0[1]) / 6);
                var cp2x = p2[0] - (p3[0] - p1[0]) / 6;
                var cp2y = clamp(p2[1] - (p3[1] - p1[1]) / 6);
                d += ' C' + cp1x.toFixed(2) + ' ' + cp1y.toFixed(2) + ', ' +
                    cp2x.toFixed(2) + ' ' + cp2y.toFixed(2) + ', ' +
                    p2[0].toFixed(2) + ' ' + p2[1].toFixed(2);
            }
            return d;
        }

        function drawMessage(message) {
            var W = Math.max(300, Math.min(1200, Math.round(wrap.clientWidth || 960)));
            var H = W < 520 ? 292 : 350;
            state.W = W;
            state.H = H;
            state.padL = W < 420 ? 38 : 54;
            state.padR = W < 520 ? 12 : 22;
            state.padT = 14;
            state.padB = W < 520 ? 38 : 46;
            state.plotW = W - state.padL - state.padR;
            state.plotH = H - state.padT - state.padB;
            svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H);
            clearNode(svg);
            svg.appendChild(el('rect', {
                x: state.padL,
                y: state.padT,
                width: state.plotW,
                height: state.plotH,
                fill: '#faf5f3',
                rx: 12
            }));
            svg.appendChild(el('text', {
                x: state.padL + state.plotW / 2,
                y: state.padT + state.plotH / 2,
                'text-anchor': 'middle',
                'dominant-baseline': 'middle',
                style: 'font-size:13px;fill:#806e71'
            }, message));
            state.hoverGroup = null;
            state.xFor = null;
            state.yFor = null;
            hideTooltip();
        }

        function renderChart() {
            var selected = selectedFromForm().filter(function (key) {
                return Object.prototype.hasOwnProperty.call(metrics, key);
            });
            state.selected = selected;
            state.hoverIndex = -1;
            hideTooltip();

            if (!data.length) {
                drawMessage(noDataLabel);
                return;
            }
            if (!selected.length) {
                drawMessage(noMetricsLabel);
                return;
            }

            var n = data.length;
            var maxValue = 0;
            data.forEach(function (row) {
                selected.forEach(function (key) {
                    maxValue = Math.max(maxValue, num(row[key]));
                });
            });

            if (maxValue <= 0) {
                drawMessage(noDataLabel);
                return;
            }

            var scale = scaleFor(maxValue);
            state.maxY = scale.max;
            state.step = scale.step;

            var W = Math.max(300, Math.min(1200, Math.round(wrap.clientWidth || 960)));
            var H = W < 520 ? 292 : 350;
            var padL = W < 420 ? 38 : 54;
            var padR = W < 520 ? 12 : 22;
            var padT = 14;
            var padB = W < 520 ? 38 : 46;
            var plotW = W - padL - padR;
            var plotH = H - padT - padB;
            state.W = W;
            state.H = H;
            state.padL = padL;
            state.padR = padR;
            state.padT = padT;
            state.padB = padB;
            state.plotW = plotW;
            state.plotH = plotH;
            svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H);

            var xFor = function (index) {
                return n <= 1 ? padL + plotW / 2 : padL + (index / (n - 1)) * plotW;
            };
            var yFor = function (value) {
                return padT + plotH - (Math.min(num(value), state.maxY) / state.maxY) * plotH;
            };
            state.xFor = xFor;
            state.yFor = yFor;

            clearNode(svg);
            svg.setAttribute('aria-label', config.title || 'Traffic chart');

            // Horizontal grid lines + Y labels.
            for (var value = 0; value <= state.maxY + 0.0001; value += state.step) {
                var y = yFor(value);
                svg.appendChild(el('line', {
                    x1: padL,
                    y1: y,
                    x2: padL + plotW,
                    y2: y,
                    stroke: value === 0 ? '#dccbc6' : '#f0e4e0',
                    'stroke-width': value === 0 ? 1.2 : 1
                }));
                svg.appendChild(el('text', {
                    x: padL - 10,
                    y: y + 4,
                    'text-anchor': 'end'
                }, fmt(Math.round(value * 100) / 100)));
                if (value > 4000) {
                    break;
                }
            }

            // X labels: at most 8, evenly spaced.
            var maxLabels = Math.min(8, Math.max(2, Math.floor(plotW / 105)));
            var indices = [];
            if (n <= maxLabels) {
                for (var j = 0; j < n; j++) {
                    indices.push(j);
                }
            } else {
                for (var k = 0; k < maxLabels; k++) {
                    var idx = Math.round((k * (n - 1)) / (maxLabels - 1));
                    if (indices.indexOf(idx) === -1) {
                        indices.push(idx);
                    }
                }
            }
            indices.forEach(function (i) {
                var row = data[i] || {};
                var label = row.label || row.date || '';
                var anchor = i === 0 ? 'start' : (i === n - 1 ? 'end' : 'middle');
                svg.appendChild(el('text', {
                    x: xFor(i),
                    y: H - 16,
                    'text-anchor': anchor
                }, label));
            });

            // Curved series lines.
            selected.forEach(function (key) {
                var metric = metrics[key] || {};
                var points = data.map(function (row, i) {
                    return [xFor(i), yFor(row[key])];
                });
                svg.appendChild(el('path', {
                    d: smoothPath(points),
                    fill: 'none',
                    stroke: metric.color || '#4285F4',
                    'stroke-width': 2.6,
                    'stroke-linecap': 'round',
                    'stroke-linejoin': 'round',
                    'vector-effect': 'non-scaling-stroke'
                }));
            });

            // Hover layer.
            var hoverGroup = el('g', { 'data-ana-hover': '1' });
            svg.appendChild(hoverGroup);
            state.hoverGroup = hoverGroup;
        }

        function hideTooltip() {
            if (tooltip) {
                tooltip.hidden = true;
            }
        }

        function showHover(event) {
            if (!state.xFor || !state.yFor || !state.selected.length || !state.hoverGroup) {
                hideTooltip();
                return;
            }
            var n = data.length;
            var rect = svg.getBoundingClientRect();
            if (!rect.width) {
                return;
            }
            var mx = ((event.clientX - rect.left) / rect.width) * state.W;
            var ratio = n <= 1 ? 0 : (mx - state.padL) / state.plotW;
            var index = n <= 1 ? 0 : Math.round(ratio * (n - 1));
            index = Math.max(0, Math.min(n - 1, index));

            if (state.hoverIndex === index && state.hoverGroup.childNodes.length) {
                positionTooltip(event);
                return;
            }
            state.hoverIndex = index;
            clearNode(state.hoverGroup);
            state.hoverGroup.appendChild(el('line', {
                x1: state.xFor(index),
                y1: state.padT,
                x2: state.xFor(index),
                y2: state.padT + state.plotH,
                stroke: '#b9a29d',
                'stroke-width': 1,
                'stroke-dasharray': '4 4'
            }));

            var row = data[index] || {};
            if (tooltip) {
                clearNode(tooltip);
                var title = document.createElement('span');
                title.className = 'ana-chart-tooltip-title';
                title.textContent = row.date || row.label || '';
                tooltip.appendChild(title);

                state.selected.forEach(function (key) {
                    var metric = metrics[key] || {};
                    var pointY = state.yFor(row[key]);
                    state.hoverGroup.appendChild(el('circle', {
                        cx: state.xFor(index),
                        cy: pointY,
                        r: 4.2,
                        fill: metric.color || '#4285F4',
                        stroke: '#ffffff',
                        'stroke-width': 2
                    }));

                    var line = document.createElement('div');
                    line.className = 'ana-chart-tooltip-row';
                    var label = document.createElement('span');
                    label.className = 'ana-chart-tooltip-label';
                    var dot = document.createElement('span');
                    dot.className = 'ana-chart-tooltip-dot';
                    dot.style.backgroundColor = metric.color || '#4285F4';
                    var text = document.createElement('span');
                    text.textContent = metric.label || key;
                    label.appendChild(dot);
                    label.appendChild(text);
                    var value = document.createElement('span');
                    value.className = 'ana-chart-tooltip-value';
                    value.textContent = fmt(num(row[key]));
                    line.appendChild(label);
                    line.appendChild(value);
                    tooltip.appendChild(line);
                });
                tooltip.hidden = false;
                positionTooltip(event);
            }
        }

        function positionTooltip(event) {
            if (!tooltip || tooltip.hidden) {
                return;
            }
            var wrapRect = wrap.getBoundingClientRect();
            var left = event.clientX - wrapRect.left + 14;
            var top = event.clientY - wrapRect.top + 14;
            var maxWidth = wrap.clientWidth;
            var tw = tooltip.offsetWidth || 180;
            var th = tooltip.offsetHeight || 80;
            if (left + tw > maxWidth - 4) {
                left = event.clientX - wrapRect.left - tw - 14;
            }
            left = Math.max(4, Math.min(left, Math.max(4, maxWidth - tw - 4)));
            top = Math.max(4, Math.min(top, Math.max(4, wrap.clientHeight - th - 4)));
            tooltip.style.left = left + 'px';
            tooltip.style.top = top + 'px';
        }

        function syncUrl() {
            try {
                var url = new URL(window.location.href);
                url.searchParams.delete('metrics[]');
                url.searchParams.delete('metrics');
                state.selected.forEach(function (key) {
                    url.searchParams.append('metrics[]', key);
                });
                window.history.replaceState({}, '', url.toString());
            } catch (e) {
                // URL sync is optional.
            }
        }

        if (form) {
            form.addEventListener('change', function (event) {
                if (event.target && event.target.matches('[data-ana-metric]')) {
                    renderChart();
                    syncUrl();
                }
            });
            form.addEventListener('submit', function (event) {
                event.preventDefault();
                renderChart();
                syncUrl();
            });
        }

        svg.addEventListener('pointermove', showHover);
        svg.addEventListener('pointerdown', showHover);
        svg.addEventListener('pointerleave', function () {
            state.hoverIndex = -1;
            if (state.hoverGroup) {
                clearNode(state.hoverGroup);
            }
            hideTooltip();
        });

        renderChart();

        var resizeTimer = null;
        window.addEventListener('resize', function () {
            if (resizeTimer) {
                window.clearTimeout(resizeTimer);
            }
            resizeTimer = window.setTimeout(function () {
                renderChart();
            }, 150);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
