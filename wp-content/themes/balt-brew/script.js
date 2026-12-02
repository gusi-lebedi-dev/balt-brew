document.addEventListener('DOMContentLoaded', () => {
    // Storage can be unavailable in private/restricted contexts; controls still work.
    const cookieBanner = document.getElementById('cookieBanner');
    const acceptCookie = document.getElementById('acceptCookie');
    if (cookieBanner && acceptCookie) {
        let accepted = false;
        try { accepted = localStorage.getItem('cookieAccepted') === 'true'; } catch (_) { /* Use this visit only. */ }
        cookieBanner.classList.toggle('cookie-banner--visible', !accepted);
        acceptCookie.addEventListener('click', () => {
            try { localStorage.setItem('cookieAccepted', 'true'); } catch (_) { /* Dismiss without persistence. */ }
            cookieBanner.classList.remove('cookie-banner--visible');
        });
    }

    const loader = document.getElementById('loader');
    const loaderProgress = document.getElementById('loaderProgress');
    const heroVideos = Array.from(document.querySelectorAll('.hero__video'));
    const heroScrollButton = document.querySelector('[data-hero-scroll]');
    const mobileScreen = window.matchMedia('(max-width: 767px)');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const heroGroups = ['desktop', 'mobile'].map(format => ({
        format,
        intro: document.querySelector(`[data-hero-format="${format}"][data-hero-intro]`),
        loop: document.querySelector(`[data-hero-format="${format}"][data-hero-loop]`),
        loopStarted: false
    })).filter(group => group.intro && group.loop);

    if (heroScrollButton) {
        heroScrollButton.addEventListener('click', () => {
            const target = document.querySelector(heroScrollButton.dataset.heroScroll);
            if (!target) return;

            target.scrollIntoView({
                behavior: reducedMotion.matches ? 'auto' : 'smooth',
                block: 'start'
            });
        });
    }
    let activeGroup = null;
    let activeGeneration = 0;
    let loaderComplete = false;
    let loaderTimeout = 0;
    let heroScrollTimeout = 0;
    const scheduleHeroScroll = group => {
        if (!heroScrollButton || !heroScrollButton.hidden || group !== activeGroup || heroScrollTimeout) return;
        const generation = activeGeneration;
        heroScrollTimeout = window.setTimeout(() => {
            heroScrollTimeout = 0;
            if (group !== activeGroup || generation !== activeGeneration) return;
            heroScrollButton.hidden = false;
            requestAnimationFrame(() => requestAnimationFrame(() => {
                if (group === activeGroup && generation === activeGeneration) {
                    heroScrollButton.classList.add('hero__scroll--visible');
                    document.querySelector('.header--scroll-reveal')?.classList.add('header--revealed');
                }
            }));
        }, 8000);
    };
    const finishLoading = () => {
        if (loaderComplete) return;
        loaderComplete = true;
        clearTimeout(loaderTimeout);
        if (loaderProgress) loaderProgress.style.width = '100%';
        if (loader) {
            loader.classList.add('loader--hidden');
            loader.setAttribute('aria-hidden', 'true');
        }
    };
    const setVideoVisible = (video, visible) => {
        if (!video) return;
        video.classList.toggle('hero__video--visible', visible);
    };
    const loadVideo = video => {
        if (!video || video.getAttribute('src') || !video.dataset.src) return;
        video.src = video.dataset.src;
        video.load();
    };
    const playVideo = video => {
        if (!video || document.hidden || reducedMotion.matches) return;
        try {
            const result = video.play();
            if (result && typeof result.catch === 'function') result.catch(() => {
                // Autoplay restrictions still leave the first available frame visible.
                if (activeGroup && video === activeGroup.intro) finishLoading();
            });
        } catch (_) {
            if (activeGroup && video === activeGroup.intro) finishLoading();
        }
    };

    const revealLoop = (group, generation) => {
        if (group !== activeGroup || generation !== activeGeneration) return;
        setVideoVisible(group.loop, true);
        // Keep the intro's last frame underneath until the short crossfade completes.
        window.setTimeout(() => {
            if (group === activeGroup && generation === activeGeneration) setVideoVisible(group.intro, false);
        }, 200);
    };
    const startLoop = group => {
        if (group !== activeGroup || group.loopStarted || document.hidden || reducedMotion.matches) return;
        group.loopStarted = true;
        const generation = activeGeneration;
        loadVideo(group.loop);
        group.loop.currentTime = 0;
        playVideo(group.loop);

        if ('requestVideoFrameCallback' in group.loop) {
            group.loop.requestVideoFrameCallback(() => revealLoop(group, generation));
        } else {
            const revealAfterPaint = () => requestAnimationFrame(() => requestAnimationFrame(() => revealLoop(group, generation)));
            if (group.loop.readyState >= 2) revealAfterPaint();
            else group.loop.addEventListener('loadeddata', revealAfterPaint, { once: true });
        }
    };

    heroGroups.forEach(group => {
        group.intro.addEventListener('loadeddata', () => {
            if (group === activeGroup) {
                finishLoading();
                scheduleHeroScroll(group);
            }
        });
        group.intro.addEventListener('ended', () => startLoop(group));
        group.intro.addEventListener('error', () => {
            if (group !== activeGroup) return;
            finishLoading();
            scheduleHeroScroll(group);
            startLoop(group);
        });
    });

    const selectVideo = () => {
        const format = mobileScreen.matches ? 'mobile' : 'desktop';
        const nextGroup = heroGroups.find(group => group.format === format) || heroGroups[0];
        if (!nextGroup) return finishLoading();

        if (nextGroup === activeGroup) {
            if (reducedMotion.matches) {
                nextGroup.intro.pause();
                nextGroup.loop.pause();
            } else if (nextGroup.loopStarted) {
                playVideo(nextGroup.loop);
            } else if (nextGroup.intro.ended) {
                startLoop(nextGroup);
            } else {
                playVideo(nextGroup.intro);
            }
            return;
        }

        activeGeneration += 1;
        window.clearTimeout(heroScrollTimeout);
        heroScrollTimeout = 0;
        if (heroScrollButton && !heroScrollButton.classList.contains('hero__scroll--visible')) {
            heroScrollButton.hidden = true;
        }
        activeGroup = nextGroup;
        heroVideos.forEach(video => {
            video.pause();
            setVideoVisible(video, false);
            video.preload = video.dataset.heroFormat === format ? 'auto' : 'none';
        });
        nextGroup.loopStarted = false;
        loadVideo(nextGroup.intro);
        loadVideo(nextGroup.loop);
        if (nextGroup.intro.readyState >= 1) nextGroup.intro.currentTime = 0;
        if (nextGroup.loop.readyState >= 1) nextGroup.loop.currentTime = 0;
        setVideoVisible(nextGroup.intro, true);
        if (nextGroup.intro.readyState >= 2 || nextGroup.intro.error) {
            finishLoading();
            scheduleHeroScroll(nextGroup);
        }
        if (reducedMotion.matches) nextGroup.intro.pause();
        else playVideo(nextGroup.intro);
    };
    loaderTimeout = setTimeout(finishLoading, 5000);
    selectVideo();
    if (typeof mobileScreen.addEventListener === 'function') {
        mobileScreen.addEventListener('change', selectVideo);
        reducedMotion.addEventListener('change', selectVideo);
    } else {
        mobileScreen.addListener(selectVideo);
        reducedMotion.addListener(selectVideo);
    }
    document.addEventListener('visibilitychange', () => {
        if (!activeGroup) return;
        if (document.hidden) {
            activeGroup.intro.pause();
            activeGroup.loop.pause();
        } else if (activeGroup.loopStarted) {
            playVideo(activeGroup.loop);
        } else if (activeGroup.intro.ended) {
            startLoop(activeGroup);
        } else {
            playVideo(activeGroup.intro);
        }
    });

    const header = document.querySelector('.header');
    if (header) {
        if (!heroScrollButton) header.classList.add('header--revealed');
        const SCROLL_THRESHOLD = 160;
        let ticking = false;
        let lastScrollY = Math.max(0, window.scrollY);

        const updateHeader = () => {
            const scrollY = Math.max(0, window.scrollY);
            header.classList.toggle('header--scrolled', scrollY > SCROLL_THRESHOLD);

            if (Math.abs(scrollY - lastScrollY) > 4) {
                const canHide = !header.classList.contains('header--scroll-reveal') ||
                    header.classList.contains('header--revealed');
                header.classList.toggle('header--scrolling-down', canHide && scrollY > lastScrollY);
                lastScrollY = scrollY;
            }
            ticking = false;
        };

        const requestTick = () => {
            if (!ticking) {
                window.requestAnimationFrame(updateHeader);
                ticking = true;
            }
        };

        updateHeader();
        window.addEventListener('scroll', requestTick, { passive: true });

        const burger = header.querySelector('.header__burger');
        const mobileMenu = header.querySelector('.header__mobile-menu');
        if (burger && mobileMenu) {
            const setMenuOpen = (open) => {
                header.classList.toggle('header--menu-open', open);
                mobileMenu.classList.toggle('header__mobile-menu--open', open);
                burger.setAttribute('aria-expanded', String(open));
                burger.setAttribute('aria-label', open ? 'Закрыть меню' : 'Открыть меню');
            };

            setMenuOpen(false);
            burger.addEventListener('click', () => {
                setMenuOpen(burger.getAttribute('aria-expanded') !== 'true');
            });

            mobileMenu.querySelectorAll('.header__mobile-link').forEach((link) => {
                link.addEventListener('click', () => setMenuOpen(false));
            });

            document.addEventListener('keydown', (event) => {
                if (event.key !== 'Escape' || burger.getAttribute('aria-expanded') !== 'true') return;
                setMenuOpen(false);
                burger.focus();
            });

            document.addEventListener('click', (event) => {
                if (burger.getAttribute('aria-expanded') === 'true' && !header.contains(event.target)) {
                    setMenuOpen(false);
                }
            });

            window.addEventListener('resize', () => {
                if (window.innerWidth > 1099 && burger.getAttribute('aria-expanded') === 'true') {
                    setMenuOpen(false);
                }
            });
        }
    }
    const aboutTabs = document.querySelectorAll('[data-about-tab]');
    const aboutPanels = document.querySelectorAll('[data-about-panel]');
    const aboutPrevButton = document.querySelector('.about__tabs-arrow--prev');
    const aboutNextButton = document.querySelector('.about__tabs-arrow--next');

    if (aboutTabs.length && aboutPanels.length) {
        const tabs = Array.from(aboutTabs);
        const tabList = tabs[0].parentElement;
        const desktopTabs = window.matchMedia('(min-width: 769px)');
        const scrollableTabs = tabs.length > 4;
        const updateTabArrows = () => {
            const desktop = desktopTabs.matches;
            const maxScroll = tabList.scrollWidth - tabList.clientWidth;
            if (aboutPrevButton) {
                aboutPrevButton.disabled = desktop && (!scrollableTabs || tabList.scrollLeft <= 1);
                aboutPrevButton.setAttribute('aria-label', desktop ? 'Прокрутить вкладки влево' : 'Предыдущий раздел');
            }
            if (aboutNextButton) {
                aboutNextButton.disabled = desktop && (!scrollableTabs || tabList.scrollLeft >= maxScroll - 1);
                aboutNextButton.setAttribute('aria-label', desktop ? 'Прокрутить вкладки вправо' : 'Следующий раздел');
            }
        };
        let tabDrag = null;
        let suppressTabClick = false;
        const finishTabDrag = (event) => {
            if (!tabDrag || (event.pointerId !== undefined && event.pointerId !== tabDrag.id)) return;
            const drag = tabDrag;
            tabDrag = null;
            suppressTabClick = drag.moved;
            tabList.classList.remove('about__tabs--dragging');
            if (tabList.hasPointerCapture(drag.id)) tabList.releasePointerCapture(drag.id);
        };

        tabList.addEventListener('pointerdown', (event) => {
            suppressTabClick = false;
            if (event.pointerType !== 'mouse' || event.button !== 0
                || !desktopTabs.matches || !scrollableTabs
                || tabList.scrollWidth <= tabList.clientWidth) return;
            tabDrag = { id: event.pointerId, x: event.clientX, scrollLeft: tabList.scrollLeft, moved: false };
        });
        window.addEventListener('pointermove', (event) => {
            if (!tabDrag || event.pointerId !== tabDrag.id) return;
            if (!(event.buttons & 1)) {
                finishTabDrag(event);
                return;
            }
            const distance = event.clientX - tabDrag.x;
            if (!tabDrag.moved && Math.abs(distance) < 5) return;
            if (!tabDrag.moved) {
                tabDrag.moved = true;
                tabList.setPointerCapture(event.pointerId);
                tabList.classList.add('about__tabs--dragging');
            }
            tabList.scrollLeft = tabDrag.scrollLeft - distance;
            event.preventDefault();
        });
        window.addEventListener('pointerup', finishTabDrag);
        window.addEventListener('pointercancel', finishTabDrag);
        window.addEventListener('blur', finishTabDrag);
        tabList.addEventListener('lostpointercapture', finishTabDrag);
        tabList.addEventListener('click', (event) => {
            // A drag must not activate the tab under the released mouse button.
            if (!suppressTabClick || event.detail === 0) return;
            suppressTabClick = false;
            event.preventDefault();
            event.stopImmediatePropagation();
        }, true);

        const revealAboutTab = (tab) => {
            const list = tab.parentElement;
            const bounds = list.getBoundingClientRect();
            const card = tab.getBoundingClientRect();
            if (card.left < bounds.left || card.right > bounds.right) {
                list.scrollLeft += card.left - bounds.left - (list.clientWidth - card.width) / 2;
            }
        };

        const cycleAboutTab = (step) => {
            const currentIndex = tabs.findIndex((tab) => tab.getAttribute('aria-selected') === 'true');
            const nextIndex = ((currentIndex === -1 ? 0 : currentIndex) + step + tabs.length) % tabs.length;
            tabs[nextIndex].click();
        };

        aboutTabs.forEach((tab) => {
            tab.addEventListener('click', () => {
                const tabId = tab.dataset.aboutTab;

                aboutTabs.forEach((button) => {
                    const isActive = button === tab;
                    button.classList.toggle('about__card--active', isActive);
                    button.setAttribute('aria-selected', String(isActive));
                    button.tabIndex = isActive ? 0 : -1;
                });

                aboutPanels.forEach((panel) => {
                    panel.classList.toggle('about__panel--active', panel.dataset.aboutPanel === tabId);
                });
                requestAnimationFrame(() => {
                    revealAboutTab(tab);
                    updateTabArrows();
                    const activePanel = Array.from(aboutPanels).find((panel) => panel.dataset.aboutPanel === tabId);
                    activePanel?.dispatchEvent(new Event('about:panel-visible'));
                });
            });
            tab.addEventListener('keydown', (event) => {
                const index = tabs.indexOf(tab);
                let target;
                if (event.key === 'ArrowRight') target = (index + 1) % aboutTabs.length;
                if (event.key === 'ArrowLeft') target = (index - 1 + aboutTabs.length) % aboutTabs.length;
                if (event.key === 'Home') target = 0;
                if (event.key === 'End') target = aboutTabs.length - 1;
                if (target === undefined) return;
                event.preventDefault();
                aboutTabs[target].click();
                aboutTabs[target].focus({ preventScroll: true });
            });
        });

        const navigateAboutTabs = (direction) => {
            if (!desktopTabs.matches) {
                cycleAboutTab(direction);
                return;
            }
            if (!scrollableTabs) return;
            const step = tabs[0].getBoundingClientRect().width + (parseFloat(getComputedStyle(tabList).columnGap) || 0);
            tabList.scrollBy({
                left: direction * step,
                behavior: reducedMotion.matches ? 'instant' : 'smooth'
            });
        };
        aboutPrevButton?.addEventListener('click', () => navigateAboutTabs(-1));
        aboutNextButton?.addEventListener('click', () => navigateAboutTabs(1));
        tabList.addEventListener('scroll', updateTabArrows, { passive: true });
        window.addEventListener('resize', updateTabArrows);
        if ('ResizeObserver' in window) new ResizeObserver(updateTabArrows).observe(tabList);

        requestAnimationFrame(() => {
            revealAboutTab(tabs.find(tab => tab.getAttribute('aria-selected') === 'true') || aboutTabs[0]);
            updateTabArrows();
        });
    }

    const aboutSection = document.querySelector('.about');
    if (aboutSection && aboutPanels.length) {
        let fadeFrame = 0;
        const updateAboutFade = () => {
            fadeFrame = 0;
            const panel = aboutSection.querySelector('.about__panel--active');
            const content = panel?.querySelector('.about__history-content');
            if (!content || content.classList.contains('about__history-content--switching')) {
                aboutSection.classList.remove('about--has-more-content');
                return;
            }

            const remaining = content.scrollHeight - content.clientHeight - content.scrollTop;
            const fadeBuffer = Math.min(80, content.clientHeight * 0.2);
            aboutSection.classList.toggle('about--has-more-content', remaining > fadeBuffer + 2);
        };
        const scheduleAboutFade = () => {
            if (fadeFrame) window.cancelAnimationFrame(fadeFrame);
            fadeFrame = window.requestAnimationFrame(updateAboutFade);
        };

        aboutPanels.forEach((panel) => {
            const content = panel.querySelector('.about__history-content');
            if (!content) return;
            content.addEventListener('scroll', scheduleAboutFade, { passive: true });
            content.addEventListener('load', (event) => {
                if (event.target.tagName === 'IMG') scheduleAboutFade();
            }, true);
            content.addEventListener('about:content-change', scheduleAboutFade);
            panel.addEventListener('about:panel-visible', scheduleAboutFade);

            if ('ResizeObserver' in window) {
                const copyResizeObserver = new ResizeObserver(scheduleAboutFade);
                copyResizeObserver.observe(content);
                content.querySelectorAll('.about__timeline-text').forEach((copy) => {
                    copyResizeObserver.observe(copy);
                });
            }
        });
        window.addEventListener('resize', scheduleAboutFade);
        scheduleAboutFade();
    }

    const brewerSlides = document.querySelectorAll('.about__brewers-slide');
    const brewerPrevBtn = document.querySelector('.about__brewers-arrow--prev');
    const brewerNextBtn = document.querySelector('.about__brewers-arrow--next');

    if (brewerSlides.length && brewerPrevBtn && brewerNextBtn) {
        const showBrewerSlide = (index) => {
            const total = brewerSlides.length;
            const activeIndex = (index + total) % total;
            brewerSlides.forEach((slide, i) => {
                slide.classList.toggle('about__brewers-slide--active', i === activeIndex);
            });
        };

        const activeBrewerIndex = () => {
            const idx = Array.from(brewerSlides).findIndex((s) => s.classList.contains('about__brewers-slide--active'));
            return idx === -1 ? 0 : idx;
        };

        brewerPrevBtn.addEventListener('click', () => showBrewerSlide(activeBrewerIndex() - 1));
        brewerNextBtn.addEventListener('click', () => showBrewerSlide(activeBrewerIndex() + 1));
    }

    const aboutTimelines = document.querySelectorAll('.about__panel');

    aboutTimelines.forEach((panel) => {
        const timeline = panel.querySelector('.timeline');
        const content = panel.querySelector('.about__history-content');
        const items = Array.from(panel.querySelectorAll('[data-about-event-target]'));
        const texts = Array.from(panel.querySelectorAll('[data-about-event]'));

        if (!timeline || !content || !items.length || !texts.length) return;

        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
        let activeIndex = Math.max(0, items.findIndex((item) => item.classList.contains('timeline__item--active')));
        let finishTextTransition = null;
        let activeTextIncomingLayer = null;

        timeline.classList.add('timeline--animated');
        content.setAttribute('aria-live', 'polite');
        content.setAttribute('aria-atomic', 'true');

        const eventIdAt = (index) => items[index]?.dataset.aboutEventTarget;

        const updateTimelineViewport = () => {
            timeline.style.setProperty('--timeline-viewport-width', `${timeline.clientWidth}px`);
        };

        const alignTimelineItem = (item, smooth = false) => {
            if (!item || timeline.clientWidth === 0) return;
            const itemCenter = item.offsetLeft + item.offsetWidth / 2;
            const targetAnchor = timeline.clientWidth / 2;
            const maxScrollLeft = Math.max(0, timeline.scrollWidth - timeline.clientWidth);
            const nextScrollLeft = Math.max(
                0,
                Math.min(maxScrollLeft, itemCenter - targetAnchor)
            );

            timeline.scrollTo({
                left: nextScrollLeft,
                behavior: smooth && !reducedMotion.matches ? 'smooth' : 'auto'
            });
        };

        const showText = (eventId) => {
            texts.forEach((text) => {
                const isActive = text.dataset.aboutEvent === eventId;
                text.classList.toggle('about__timeline-text--active', isActive);
                text.setAttribute('aria-hidden', String(!isActive));
            });
            content.dispatchEvent(new Event('about:content-change'));
        };

        const updateItems = () => {
            items.forEach((item, index) => {
                const isActive = index === activeIndex;
                item.classList.toggle('timeline__item--active', isActive);
                item.setAttribute('aria-pressed', String(isActive));
                item.tabIndex = isActive ? 0 : -1;
                if (isActive) item.setAttribute('aria-current', 'date');
                else item.removeAttribute('aria-current');
            });
        };

        const cloneTextLayer = (source, modifier) => {
            const clone = source.cloneNode(true);
            clone.classList.add('about__timeline-fx-layer', modifier);
            clone.classList.remove('about__timeline-text--active');
            clone.removeAttribute('data-about-event');
            clone.setAttribute('aria-hidden', 'true');
            clone.setAttribute('inert', '');
            clone.querySelectorAll('[id]').forEach((element) => element.removeAttribute('id'));
            return clone;
        };

        const animateText = (fromEventId, toEventId) => {
            let outgoingVisual = null;
            if (activeTextIncomingLayer?.isConnected) {
                const style = getComputedStyle(activeTextIncomingLayer);
                outgoingVisual = {
                    opacity: style.opacity,
                    transform: style.transform
                };
            }
            if (finishTextTransition) finishTextTransition();

            const outgoing = texts.find((text) => text.dataset.aboutEvent === fromEventId);
            const incoming = texts.find((text) => text.dataset.aboutEvent === toEventId);
            if (!outgoing || !incoming || outgoing === incoming || reducedMotion.matches) {
                showText(toEventId);
                return;
            }

            content.scrollTop = 0;
            const effect = document.createElement('div');
            effect.className = 'about__timeline-fx';
            effect.setAttribute('aria-hidden', 'true');
            const outgoingLayer = cloneTextLayer(outgoing, 'about__timeline-fx-layer--out');
            const incomingLayer = cloneTextLayer(incoming, 'about__timeline-fx-layer--in');
            if (outgoingVisual) {
                outgoingLayer.style.setProperty('--timeline-copy-start-opacity', outgoingVisual.opacity);
                outgoingLayer.style.setProperty('--timeline-copy-start-transform', outgoingVisual.transform);
            }
            effect.append(outgoingLayer, incomingLayer);
            content.style.minHeight = `${content.getBoundingClientRect().height}px`;
            showText(toEventId);
            content.append(effect);
            content.classList.add('about__history-content--switching');
            activeTextIncomingLayer = incomingLayer;

            let finished = false;
            let timeout = 0;
            const finish = () => {
                if (finished) return;
                finished = true;
                window.clearTimeout(timeout);
                showText(toEventId);
                content.classList.remove('about__history-content--switching');
                content.style.removeProperty('min-height');
                effect.remove();
                content.dispatchEvent(new Event('about:content-change'));
                if (activeTextIncomingLayer === incomingLayer) activeTextIncomingLayer = null;
                if (finishTextTransition === finish) finishTextTransition = null;
            };

            finishTextTransition = finish;
            incomingLayer.addEventListener('animationend', (event) => {
                if (event.target === incomingLayer) finish();
            });
            timeout = window.setTimeout(finish, 650);
        };

        const selectItem = (nextIndex, moveFocus = false) => {
            if (nextIndex < 0 || nextIndex >= items.length) return;
            if (nextIndex === activeIndex) {
                if (moveFocus) items[nextIndex].focus({ preventScroll: true });
                return;
            }

            const previousIndex = activeIndex;
            const previousEventId = eventIdAt(previousIndex);
            activeIndex = nextIndex;
            const nextEventId = eventIdAt(activeIndex);

            updateItems();
            animateText(previousEventId, nextEventId);
            alignTimelineItem(items[activeIndex]);

            if (moveFocus) items[activeIndex].focus({ preventScroll: true });
        };

        items.forEach((item, index) => {
            item.addEventListener('click', () => selectItem(index));
            item.addEventListener('keydown', (event) => {
                let nextIndex;
                if (event.key === 'ArrowRight') nextIndex = Math.min(items.length - 1, index + 1);
                if (event.key === 'ArrowLeft') nextIndex = Math.max(0, index - 1);
                if (event.key === 'Home') nextIndex = 0;
                if (event.key === 'End') nextIndex = items.length - 1;
                if (nextIndex === undefined) return;
                event.preventDefault();
                selectItem(nextIndex, true);
            });
        });

        let touchStart = null;
        let suppressSwipeClick = false;
        let suppressSwipeClickTimer = 0;
        const allowTouchClick = () => {
            suppressSwipeClick = false;
            window.clearTimeout(suppressSwipeClickTimer);
        };
        timeline.addEventListener('touchstart', (event) => {
            allowTouchClick();
            if (event.touches.length !== 1) {
                touchStart = null;
                return;
            }
            const touch = event.touches[0];
            touchStart = { id: touch.identifier, x: touch.clientX, y: touch.clientY };
        }, { passive: true });
        timeline.addEventListener('touchcancel', () => { touchStart = null; }, { passive: true });
        timeline.addEventListener('touchend', (event) => {
            if (!touchStart) return;
            const touch = Array.from(event.changedTouches).find((item) => item.identifier === touchStart.id);
            if (!touch) return;
            const dx = touchStart.x - touch.clientX;
            const dy = touchStart.y - touch.clientY;
            touchStart = null;
            if (Math.abs(dx) < 40 || Math.abs(dx) <= Math.abs(dy) * 1.3) return;
            suppressSwipeClick = true;
            suppressSwipeClickTimer = window.setTimeout(allowTouchClick, 450);
            selectItem(Math.max(0, Math.min(items.length - 1, activeIndex + Math.sign(dx))));
        }, { passive: true });
        timeline.addEventListener('click', (event) => {
            if (!suppressSwipeClick) return;
            allowTouchClick();
            event.preventDefault();
            event.stopPropagation();
        }, true);

        let pointerDrag = null;
        let suppressPointerClick = false;
        let suppressPointerClickTimer = 0;
        const finishPointerDrag = (event) => {
            if (!pointerDrag || event.pointerId !== pointerDrag.id) return;
            if (timeline.hasPointerCapture(event.pointerId)) {
                timeline.releasePointerCapture(event.pointerId);
            }
            suppressPointerClick = pointerDrag.moved;
            window.clearTimeout(suppressPointerClickTimer);
            if (suppressPointerClick) {
                suppressPointerClickTimer = window.setTimeout(() => {
                    suppressPointerClick = false;
                }, 100);
            }
            pointerDrag = null;
            timeline.classList.remove('timeline--dragging');
        };

        timeline.addEventListener('pointerdown', (event) => {
            if (event.pointerType === 'touch' || event.button !== 0) return;
            pointerDrag = {
                id: event.pointerId,
                x: event.clientX,
                scrollLeft: timeline.scrollLeft,
                moved: false
            };
        });
        timeline.addEventListener('pointermove', (event) => {
            if (!pointerDrag || event.pointerId !== pointerDrag.id) return;
            const distance = event.clientX - pointerDrag.x;
            if (!pointerDrag.moved && Math.abs(distance) < 4) return;
            pointerDrag.moved = true;
            if (!timeline.hasPointerCapture(event.pointerId)) {
                timeline.setPointerCapture(event.pointerId);
            }
            timeline.classList.add('timeline--dragging');
            timeline.scrollLeft = pointerDrag.scrollLeft - distance;
            event.preventDefault();
        });
        timeline.addEventListener('pointerup', finishPointerDrag);
        timeline.addEventListener('pointercancel', finishPointerDrag);
        timeline.addEventListener('pointerleave', (event) => {
            if (!pointerDrag || pointerDrag.moved || event.pointerId !== pointerDrag.id) return;
            pointerDrag = null;
        });
        timeline.addEventListener('click', (event) => {
            if (!suppressPointerClick) return;
            suppressPointerClick = false;
            window.clearTimeout(suppressPointerClickTimer);
            event.preventDefault();
            event.stopPropagation();
        }, true);

        timeline.addEventListener('wheel', (event) => {
            if (window.matchMedia('(max-width: 768px)').matches) return;
            const distance = Math.abs(event.deltaX) > Math.abs(event.deltaY)
                ? event.deltaX
                : event.deltaY;
            if (!distance) return;

            const maxScrollLeft = Math.max(0, timeline.scrollWidth - timeline.clientWidth);
            const nextScrollLeft = Math.max(0, Math.min(maxScrollLeft, timeline.scrollLeft + distance));
            if (nextScrollLeft === timeline.scrollLeft) return;

            timeline.scrollLeft = nextScrollLeft;
            event.preventDefault();
        }, { passive: false });

        updateItems();
        showText(eventIdAt(activeIndex));
        let alignmentFrame = 0;
        const syncTimelineAlignment = () => {
            window.cancelAnimationFrame(alignmentFrame);
            alignmentFrame = window.requestAnimationFrame(() => {
                alignmentFrame = 0;
                if (timeline.clientWidth === 0) return;
                updateTimelineViewport();
                alignTimelineItem(items[activeIndex]);
            });
        };
        syncTimelineAlignment();
        panel.addEventListener('about:panel-visible', syncTimelineAlignment);
        window.addEventListener('resize', syncTimelineAlignment);
        if ('ResizeObserver' in window) {
            const timelineResizeObserver = new ResizeObserver(syncTimelineAlignment);
            timelineResizeObserver.observe(timeline);
        }
        const handleMotionPreference = () => {
            if (reducedMotion.matches && finishTextTransition) finishTextTransition();
        };
        if ('addEventListener' in reducedMotion) reducedMotion.addEventListener('change', handleMotionPreference);
        else reducedMotion.addListener(handleMotionPreference);
    });
});

document.addEventListener('DOMContentLoaded', () => {
    const modal = document.querySelector('[data-feedback-modal]');
    const form = modal?.querySelector('[data-feedback-form]');
    const dialog = modal?.querySelector('.feedback-modal__dialog');
    const formView = modal?.querySelector('[data-feedback-form-view]');
    const successView = modal?.querySelector('[data-feedback-success]');
    const status = modal?.querySelector('[data-feedback-status]');
    const submitButton = form?.querySelector('[type="submit"]');

    if (!modal || !form || !dialog || !formView || !successView || !status || !submitButton) return;

    const openButtons = Array.from(document.querySelectorAll('[data-feedback-open]'));
    const closeButtons = Array.from(modal.querySelectorAll('[data-feedback-close]'));
    const fieldErrors = new Map();
    const formTitleId = dialog.getAttribute('aria-labelledby') || 'feedback-modal-title';
    const successTitle = successView.querySelector('.feedback-modal__success-title');
    const successTitleId = 'feedback-modal-success-title';
    let opener = null;
    let requestController = null;

    if (successTitle) successTitle.id = successTitleId;
    openButtons.forEach((button) => button.setAttribute('aria-expanded', 'false'));

    modal.querySelectorAll('[data-feedback-error]').forEach((error, index) => {
        const name = error.dataset.feedbackError;
        const control = form.elements.namedItem(name);
        if (!name || !(control instanceof HTMLElement)) return;

        if (!error.id) error.id = `feedback-field-error-${index + 1}`;
        const describedBy = new Set((control.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean));
        describedBy.add(error.id);
        control.setAttribute('aria-describedby', Array.from(describedBy).join(' '));
        fieldErrors.set(name, { control, error });
    });

    const setStatus = (message = '', isError = false) => {
        status.textContent = message;
        status.classList.toggle('feedback-form__status--error', Boolean(message && isError));
        if (message && isError) status.setAttribute('role', 'alert');
        else status.removeAttribute('role');
    };

    const clearFieldError = (name) => {
        const field = fieldErrors.get(name);
        if (!field) return;
        field.error.textContent = '';
        field.control.removeAttribute('aria-invalid');
        field.control.closest('.feedback-field')?.classList.remove('feedback-field--invalid');
    };

    const clearErrors = () => {
        fieldErrors.forEach((_, name) => clearFieldError(name));
        setStatus();
    };

    const setFieldError = (name, message) => {
        const field = fieldErrors.get(name);
        if (!field || !message) return false;
        field.error.textContent = String(message);
        field.control.setAttribute('aria-invalid', 'true');
        field.control.closest('.feedback-field')?.classList.add('feedback-field--invalid');
        return true;
    };

    const setSubmitting = (isSubmitting) => {
        submitButton.disabled = isSubmitting;
        submitButton.setAttribute('aria-busy', String(isSubmitting));
        form.classList.toggle('feedback-form--submitting', isSubmitting);
    };

    const showFormView = (reset = false) => {
        if (reset) form.reset();
        clearErrors();
        formView.hidden = false;
        successView.hidden = true;
        dialog.setAttribute('aria-labelledby', formTitleId);
    };

    const focusableElements = () => Array.from(dialog.querySelectorAll(
        'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
    )).filter((element) => !element.closest('[hidden]') && element.getClientRects().length > 0);

    const openModal = (button) => {
        if (!modal.hidden) return;
        opener = button instanceof HTMLElement ? button : document.activeElement;
        showFormView(true);
        modal.hidden = false;
        document.body.classList.add('feedback-modal-open');
        openButtons.forEach((openButton) => openButton.setAttribute('aria-expanded', 'true'));
        requestAnimationFrame(() => {
            if (modal.hidden) return;
            modal.classList.add('feedback-modal--open');
            const firstControl = form.querySelector('input:not([type="hidden"]), select, textarea');
            (firstControl || dialog).focus({ preventScroll: true });
        });
    };

    const closeModal = () => {
        if (modal.hidden) return;
        if (requestController) {
            requestController.abort();
            requestController = null;
        }
        setSubmitting(false);
        modal.classList.remove('feedback-modal--open');
        modal.hidden = true;
        document.body.classList.remove('feedback-modal-open');
        openButtons.forEach((openButton) => openButton.setAttribute('aria-expanded', 'false'));

        const focusTarget = opener;
        opener = null;
        if (focusTarget instanceof HTMLElement && focusTarget.isConnected) {
            focusTarget.focus({ preventScroll: true });
        }
    };

    const validateForm = () => {
        clearErrors();
        const valueOf = (name) => String(form.elements.namedItem(name)?.value || '').trim();
        const errors = {};

        ['name', 'phone', 'product', 'factory', 'message'].forEach((name) => {
            if (!valueOf(name)) errors[name] = 'Заполните поле';
        });

        if (valueOf('phone') && valueOf('phone').replace(/\D/g, '').length < 7) {
            errors.phone = 'Проверьте номер телефона';
        }

        const emailControl = form.elements.namedItem('email');
        if (valueOf('email') && emailControl instanceof HTMLInputElement && emailControl.validity.typeMismatch) {
            errors.email = 'Проверьте адрес почты';
        }

        let firstInvalid = null;
        Object.entries(errors).forEach(([name, message]) => {
            if (setFieldError(name, message) && !firstInvalid) firstInvalid = fieldErrors.get(name)?.control;
        });

        if (firstInvalid) {
            setStatus('Проверьте заполнение формы.', true);
            firstInvalid.focus({ preventScroll: true });
            return false;
        }
        return true;
    };

    const showServerErrors = (data) => {
        const errors = data && typeof data.fields === 'object' && data.fields ? data.fields : {};
        let firstInvalid = null;
        Object.entries(errors).forEach(([name, message]) => {
            if (setFieldError(name, message) && !firstInvalid) firstInvalid = fieldErrors.get(name)?.control;
        });
        setStatus(data?.message || 'Не удалось отправить обращение. Попробуйте ещё раз позже.', true);
        firstInvalid?.focus({ preventScroll: true });
    };

    openButtons.forEach((button) => button.addEventListener('click', () => openModal(button)));
    closeButtons.forEach((button) => button.addEventListener('click', closeModal));

    fieldErrors.forEach(({ control }, name) => {
        const clear = () => clearFieldError(name);
        control.addEventListener('input', clear);
        control.addEventListener('change', clear);
    });

    document.addEventListener('keydown', (event) => {
        if (modal.hidden) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            closeModal();
            return;
        }
        if (event.key !== 'Tab') return;

        const focusable = focusableElements();
        if (!focusable.length) {
            event.preventDefault();
            dialog.focus({ preventScroll: true });
            return;
        }

        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && (document.activeElement === first || !dialog.contains(document.activeElement))) {
            event.preventDefault();
            last.focus({ preventScroll: true });
        } else if (!event.shiftKey && (document.activeElement === last || !dialog.contains(document.activeElement))) {
            event.preventDefault();
            first.focus({ preventScroll: true });
        }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (submitButton.disabled || !validateForm()) return;

        setSubmitting(true);
        setStatus();
        const controller = new AbortController();
        requestController = controller;

        try {
            const response = await fetch(form.getAttribute('action'), {
                method: 'POST',
                body: new FormData(form),
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal
            });
            const payload = await response.json();
            const data = payload && typeof payload.data === 'object' && payload.data ? payload.data : {};

            if (!response.ok || !payload?.success) {
                showServerErrors(data);
                return;
            }

            clearErrors();
            formView.hidden = true;
            successView.hidden = false;
            dialog.setAttribute('aria-labelledby', successTitle ? successTitleId : formTitleId);
            successView.querySelector('button')?.focus({ preventScroll: true });
        } catch (error) {
            if (error?.name !== 'AbortError') {
                setStatus('Не удалось отправить обращение. Проверьте соединение и попробуйте ещё раз.', true);
            }
        } finally {
            if (requestController === controller) {
                requestController = null;
                setSubmitting(false);
            }
        }
    });
});

document.addEventListener('DOMContentLoaded', () => {
    const prepositions = [
        'в', 'во',
        'на',
        'за',
        'из', 'изо', 'и',
        'к', 'ко',
        'с', 'со',
        'у',
        'о', 'об', 'обо',
        'от', 'ото',
        'до',
        'по',
        'под', 'подо',
        'над', 'надо',
        'без',
        'при',
        'про',
        'для',
        'мы',
        'через'
    ];

    const regexp = new RegExp(
        `(^|\\s)(${prepositions.join('|')})\\s+`,
        'gi'
    );

    function processTextNode(node) {
        node.nodeValue = node.nodeValue.replace(
            regexp,
            '$1$2\u00A0'
        );
    }

    function walk(node) {
        if (node.nodeType === Node.TEXT_NODE) {
            processTextNode(node);
            return;
        }

        if (node.nodeType !== Node.ELEMENT_NODE) return;

        const excludedTags = [
            'SCRIPT',
            'STYLE',
            'TEXTAREA',
            'INPUT',
            'SELECT',
            'OPTION',
            'CODE',
            'PRE'
        ];

        if (excludedTags.includes(node.tagName)) return;

        node.childNodes.forEach(walk);
    }

    walk(document.body);
});

document.addEventListener('DOMContentLoaded', () => {
    const previews = document.querySelectorAll('.news__text, .author__text');
    if (!previews.length) return;

    const updatePreviewLines = () => {
        previews.forEach((preview) => {
            const styles = getComputedStyle(preview);
            const lineHeight = parseFloat(styles.lineHeight) || parseFloat(styles.fontSize) * 1.2;
            const availableHeight = Math.min(600, preview.getBoundingClientRect().height);
            const lines = Math.max(1, Math.floor(availableHeight / lineHeight + 0.0001));
            const value = String(lines);
            if (preview.style.getPropertyValue('--preview-lines') !== value) {
                preview.style.setProperty('--preview-lines', value);
            }
        });
    };

    let pendingFrame = 0;
    const scheduleUpdate = () => {
        if (pendingFrame) return;
        pendingFrame = requestAnimationFrame(() => {
            pendingFrame = 0;
            updatePreviewLines();
        });
    };

    if ('ResizeObserver' in window) {
        const observer = new ResizeObserver(scheduleUpdate);
        previews.forEach((preview) => observer.observe(preview.parentElement));
    }
    window.addEventListener('resize', scheduleUpdate);
    if (document.fonts) document.fonts.ready.then(scheduleUpdate);
    scheduleUpdate();
});
