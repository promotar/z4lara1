/*!
 * Hero slider.
 * Behaviour only: slides, arrows, dots, autoplay, swipe, keyboard, a11y.
 * Slide content lives in the Page Builder page, so it stays editable.
 */
(function () {
    'use strict';

    var INTERVAL = 7000;
    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function direction() {
        return (document.documentElement.getAttribute('dir') || 'ltr').toLowerCase();
    }

    function init(root) {
        if (!root || root.dataset.artSliderReady === '1') {
            return;
        }

        var slides = Array.prototype.slice.call(root.querySelectorAll('[data-art-slide]'));

        if (slides.length === 0) {
            return;
        }

        root.dataset.artSliderReady = '1';
        root.classList.add('is-ready');

        var dots = Array.prototype.slice.call(root.querySelectorAll('[data-art-dot]'));
        var prev = root.querySelector('[data-art-prev]');
        var next = root.querySelector('[data-art-next]');
        var index = 0;
        var timer = null;
        var paused = false;

        function render() {
            slides.forEach(function (slide, i) {
                var on = i === index;
                slide.classList.toggle('is-active', on);
                slide.setAttribute('aria-hidden', on ? 'false' : 'true');
            });

            dots.forEach(function (dot, i) {
                var on = i === index;
                dot.classList.toggle('is-active', on);
                dot.setAttribute('aria-current', on ? 'true' : 'false');
                dot.setAttribute('tabindex', on ? '0' : '-1');
            });
        }

        function show(target) {
            index = (target + slides.length) % slides.length;
            render();
        }

        function stop() {
            if (timer) {
                window.clearInterval(timer);
                timer = null;
            }
        }

        function play() {
            if (reduceMotion) {
                return;
            }

            stop();
            timer = window.setInterval(function () {
                if (!paused && !document.hidden) {
                    show(index + 1);
                }
            }, INTERVAL);
        }

        function restart() {
            stop();
            play();
        }

        if (prev) {
            prev.addEventListener('click', function () { show(index - 1); restart(); });
        }

        if (next) {
            next.addEventListener('click', function () { show(index + 1); restart(); });
        }

        dots.forEach(function (dot) {
            dot.addEventListener('click', function () {
                show(parseInt(dot.dataset.artDot || '0', 10));
                restart();
            });
        });

        root.addEventListener('mouseenter', function () { paused = true; });
        root.addEventListener('mouseleave', function () { paused = false; });
        root.addEventListener('focusin', function () { paused = true; });
        root.addEventListener('focusout', function (event) {
            if (!root.contains(event.relatedTarget)) {
                paused = false;
            }
        });

        document.addEventListener('visibilitychange', function () {
            paused = document.hidden;
        });

        root.addEventListener('keydown', function (event) {
            var rtl = direction() === 'rtl';

            if (event.key === 'ArrowLeft') {
                show(index + (rtl ? 1 : -1));
                restart();
            } else if (event.key === 'ArrowRight') {
                show(index + (rtl ? -1 : 1));
                restart();
            }
        });

        var touchX = 0;
        var touchY = 0;

        root.addEventListener('touchstart', function (event) {
            var touch = event.changedTouches[0];
            touchX = touch.clientX;
            touchY = touch.clientY;
        }, { passive: true });

        root.addEventListener('touchend', function (event) {
            var touch = event.changedTouches[0];
            var dx = touch.clientX - touchX;
            var dy = touch.clientY - touchY;

            if (Math.abs(dx) < 45 || Math.abs(dx) < Math.abs(dy)) {
                return;
            }

            var forward = direction() === 'rtl' ? dx > 0 : dx < 0;
            show(index + (forward ? 1 : -1));
            restart();
        }, { passive: true });

        // Reset so the entrance animation runs on first load.
        slides.forEach(function (slide) { slide.classList.remove('is-active'); });
        void root.offsetWidth;

        render();
        play();
    }

    function boot() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-art-slider]'), init);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();

/* ==========================================================================
   Infinite auto scroller (generic Page Builder frontend component)
   - Native horizontal scrolling on touch devices
   - Grab/drag with mouse/pen, horizontal wheel, keyboard
   - Seamless infinite loop with auto-scroll
   Markup:
   <div data-pb-infinite-scroller data-pb-scroller-speed="46">
     <div data-pb-scroller-track>
       <div data-pb-scroller-group>... repeated items ...</div>
     </div>
   </div>
   ========================================================================== */
(function () {
    'use strict';

    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function init(root) {
        if (!root || root.dataset.pbScrollerReady === '1') {
            return;
        }

        var track = root.querySelector('[data-pb-scroller-track]');
        var original = root.querySelector('[data-pb-scroller-group]');

        if (!track || !original) {
            return;
        }

        root.dataset.pbScrollerReady = '1';
        root.classList.add('is-enhanced');

        if (!root.hasAttribute('tabindex')) {
            root.setAttribute('tabindex', '0');
        }

        var configuredSpeed = parseFloat(root.getAttribute('data-pb-scroller-speed') || '46');
        var speed = isFinite(configuredSpeed) && configuredSpeed > 0 ? configuredSpeed : 46;
        var loopWidth = 0;
        var clones = [];
        var dragging = false;
        var pointerActive = false;
        var pointerId = null;
        var startX = 0;
        var startY = 0;
        var startScroll = 0;
        var lastX = 0;
        var lastTime = 0;
        var velocity = 0;
        var moved = false;
        var suppressClick = false;
        var hovering = false;
        var lastFrame = 0;
        var resumeAt = 0;
        var touching = false;

        function makeNonDraggable(scope) {
            var draggables = scope.querySelectorAll('a, img');

            for (var i = 0; i < draggables.length; i++) {
                draggables[i].setAttribute('draggable', 'false');
            }
        }

        makeNonDraggable(original);

        // Links are natively draggable in browsers; stop that so pointer movement scrolls the rail.
        root.addEventListener('dragstart', function (event) {
            event.preventDefault();
        });

        function groupWidth() {
            return original.getBoundingClientRect().width;
        }

        function ensureClones() {
            var width = groupWidth();

            if (!width) {
                return;
            }

            // Keep enough repeated groups for seamless wrapping in both directions.
            var totalNeeded = Math.max(4, Math.ceil(root.clientWidth / width) + 3);

            while (clones.length + 1 < totalNeeded) {
                var clone = original.cloneNode(true);
                clone.setAttribute('aria-hidden', 'true');

                var focusables = clone.querySelectorAll('a, button, input, select, textarea, [tabindex]');

                for (var i = 0; i < focusables.length; i++) {
                    focusables[i].setAttribute('tabindex', '-1');
                    focusables[i].setAttribute('aria-hidden', 'true');
                }

                makeNonDraggable(clone);
                track.appendChild(clone);
                clones.push(clone);
            }

            loopWidth = width;
        }

        function normalizeOffset(value) {
            if (!loopWidth) {
                return 0;
            }

            var relative = (value - loopWidth) % loopWidth;

            if (relative < 0) {
                relative += loopWidth;
            }

            return loopWidth + relative;
        }

        function setScrollPosition(value) {
            if (!loopWidth) {
                return;
            }

            var next = normalizeOffset(value);

            if (Math.abs(root.scrollLeft - next) > 0.05) {
                root.scrollLeft = next;
            }
        }

        function wrapNativeScroll() {
            if (!loopWidth) {
                return;
            }

            var x = root.scrollLeft;

            if (x >= loopWidth * 2 - 0.5) {
                root.scrollLeft = x - loopWidth;
            } else if (x < loopWidth - 0.5) {
                root.scrollLeft = x + loopWidth;
            }
        }

        function endPointer(event) {
            if (!pointerActive) {
                return;
            }

            if (event && pointerId !== null && event.pointerId !== undefined && event.pointerId !== pointerId) {
                return;
            }

            var wasDragging = dragging;
            var releasedId = pointerId;

            if (releasedId !== null && root.releasePointerCapture) {
                try {
                    root.releasePointerCapture(releasedId);
                } catch (error) {
                    // Capture may already be released by the browser.
                }
            }

            if (performance.now() - lastTime > 90) {
                velocity = 0;
            }

            pointerActive = false;
            dragging = false;
            pointerId = null;
            root.classList.remove('is-dragging');
            document.body.classList.remove('ist2-scroller-dragging');

            if (wasDragging) {
                suppressClick = true;
                window.setTimeout(function () {
                    suppressClick = false;
                }, 120);
                resumeAt = performance.now() + 350;
            } else {
                velocity = 0;
            }
        }

        function endTouch() {
            touching = false;
            resumeAt = performance.now() + 900;
        }

        function tick(now) {
            if (!lastFrame) {
                lastFrame = now;
            }

            var dt = Math.min(0.05, (now - lastFrame) / 1000);
            lastFrame = now;

            if (!dragging && loopWidth > 0) {
                if (Math.abs(velocity) > 12) {
                    setScrollPosition(root.scrollLeft + velocity * dt);
                    velocity *= Math.pow(0.06, dt);
                } else if (!reduceMotion && !document.hidden && !touching && now >= resumeAt) {
                    velocity = 0;
                    var factor = hovering ? 0.38 : 1;
                    var x = root.scrollLeft;

                    if (x >= loopWidth * 2 - 0.5) {
                        x -= loopWidth;
                    } else if (x < loopWidth - 0.5) {
                        x += loopWidth;
                    }

                    x += speed * factor * dt;
                    root.scrollLeft = x >= loopWidth * 2 ? x - loopWidth : x;
                }
            }

            window.requestAnimationFrame(tick);
        }

        ensureClones();

        // Start in the middle group so touch scrolling can move both ways immediately.
        root.scrollLeft = loopWidth;

        root.addEventListener('scroll', wrapNativeScroll, { passive: true });

        root.addEventListener('touchstart', function () {
            touching = true;
            velocity = 0;
            resumeAt = performance.now() + 400;
        }, { passive: true });

        root.addEventListener('touchmove', function () {
            resumeAt = performance.now() + 300;
        }, { passive: true });

        root.addEventListener('touchend', endTouch, { passive: true });
        root.addEventListener('touchcancel', endTouch, { passive: true });

        root.addEventListener('pointerdown', function (event) {
            if (event.pointerType === 'touch') {
                return;
            }

            if (event.pointerType === 'mouse' && event.button !== 0) {
                return;
            }

            if (event.pointerType === 'pen' && event.button !== 0 && event.button !== -1) {
                return;
            }

            pointerActive = true;
            dragging = true;
            pointerId = event.pointerId;
            startX = event.clientX;
            startScroll = root.scrollLeft;
            lastX = event.clientX;
            lastTime = performance.now();
            velocity = 0;
            moved = false;
            root.classList.add('is-dragging');
            document.body.classList.add('ist2-scroller-dragging');

            if (root.setPointerCapture) {
                try {
                    root.setPointerCapture(event.pointerId);
                } catch (error) {
                    // Pointer capture is optional.
                }
            }

            if (event.cancelable) {
                event.preventDefault();
            }
        });

        window.addEventListener('pointermove', function (event) {
            if (!pointerActive || event.pointerId !== pointerId || event.pointerType === 'touch') {
                return;
            }

            var totalX = event.clientX - startX;
            var now = performance.now();
            var dx = event.clientX - lastX;
            var elapsed = Math.max(8, now - lastTime);
            velocity = Math.max(-2800, Math.min(2800, -(dx / elapsed) * 1000));
            moved = Math.abs(totalX) > 2;
            lastX = event.clientX;
            lastTime = now;

            setScrollPosition(startScroll - totalX);

            if (event.cancelable) {
                event.preventDefault();
            }
        }, { passive: false });

        window.addEventListener('pointerup', endPointer);
        window.addEventListener('pointercancel', endPointer);
        window.addEventListener('blur', function () {
            endPointer();
        });

        root.addEventListener('click', function (event) {
            if (suppressClick) {
                suppressClick = false;
                event.preventDefault();
                event.stopPropagation();
            }
        }, true);

        root.addEventListener('wheel', function (event) {
            var horizontal = Math.abs(event.deltaX) > Math.abs(event.deltaY);
            var delta = horizontal ? event.deltaX : (event.shiftKey ? event.deltaY : 0);

            if (!delta) {
                return;
            }

            event.preventDefault();
            velocity = 0;
            resumeAt = performance.now() + 650;
            setScrollPosition(root.scrollLeft + delta * (event.deltaMode === 1 ? 28 : 1));
        }, { passive: false });

        root.addEventListener('keydown', function (event) {
            if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') {
                return;
            }

            var card = original.querySelector('.ist2-proj2, [data-pb-scroller-item]') || original.firstElementChild;
            var step = card ? card.getBoundingClientRect().width : 300;
            var direction = event.key === 'ArrowLeft' ? -1 : 1;
            event.preventDefault();
            velocity = 0;
            resumeAt = performance.now() + 650;
            setScrollPosition(root.scrollLeft + (direction * step));
        });

        root.addEventListener('mouseenter', function () {
            hovering = true;
        });

        root.addEventListener('mouseleave', function () {
            hovering = false;
        });

        function refresh() {
            ensureClones();

            if (!loopWidth) {
                return;
            }

            if (root.scrollLeft > 0) {
                setScrollPosition(root.scrollLeft);
            } else {
                root.scrollLeft = loopWidth;
            }
        }

        window.addEventListener('resize', refresh);
        window.addEventListener('load', refresh);

        var resizeTimer = null;
        var observer = window.ResizeObserver ? new ResizeObserver(function () {
            window.clearTimeout(resizeTimer);
            resizeTimer = window.setTimeout(refresh, 120);
        }) : null;

        if (observer) {
            observer.observe(root);
        }

        window.requestAnimationFrame(tick);
    }

    function bootScrollers() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-pb-infinite-scroller]'), init);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bootScrollers);
    } else {
        bootScrollers();
    }
})();
