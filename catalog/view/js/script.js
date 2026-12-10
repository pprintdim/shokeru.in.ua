(() => {
    let catalogLoading = false;
    let autoLoadObserver = null;
    let autoLoadFallbackBound = false;

    function getAutoLoadMargin() {
        if (window.matchMedia && window.matchMedia("(max-width: 767px)").matches) {
            return 900;
        }

        if (window.matchMedia && window.matchMedia("(max-width: 1199px)").matches) {
            return 750;
        }

        return 600;
    }

    function getCatalogParts(html) {
        const doc = new DOMParser().parseFromString(html, "text/html");

        return {
            items: doc.querySelectorAll(".shop__results .shop__item"),
            bottom: doc.querySelector(".shop__bottom")
        };
    }

    function updateCatalog(url, mode) {
        const resultsContainer = document.querySelector(".shop__results");
        const bottomContainer = document.querySelector(".shop__bottom");

        if (!url || !resultsContainer || catalogLoading) return;

        catalogLoading = true;
        document.querySelectorAll(".shop__more[data-next-url]").forEach(button => {
            button.disabled = true;
            button.classList.add("loading");
        });

        fetch(url, {
            headers: {
                "X-Requested-With": "XMLHttpRequest"
            }
        })
            .then(response => {
                if (!response.ok) {
                    throw new Error("Failed to load products");
                }

                return response.text();
            })
            .then(html => {
                const catalogParts = getCatalogParts(html);

                if (mode === "append") {
                    catalogParts.items.forEach(item => {
                        resultsContainer.appendChild(item);
                    });
                } else {
                    resultsContainer.replaceChildren(...catalogParts.items);
                    resultsContainer.scrollIntoView({ behavior: "smooth", block: "start" });
                }

                if (catalogParts.bottom) {
                    if (bottomContainer) {
                        bottomContainer.replaceWith(catalogParts.bottom);
                    } else {
                        resultsContainer.insertAdjacentElement("afterend", catalogParts.bottom);
                    }
                } else if (bottomContainer) {
                    bottomContainer.remove();
                }

                if (typeof window.syncProductCartButtons === "function") {
                    window.syncProductCartButtons();
                }

                if (typeof window.syncWishlistButtons === "function") {
                    window.syncWishlistButtons();
                }

                // URL оновлюємо лише для номерної пагінації (SEO/прямі посилання).
                // Автоскрол-догрузка ("append") не чіпає адресний рядок.
                if (mode !== "append") {
                    window.history.replaceState({}, "", url);
                }
            })
            .catch(() => {
                document.querySelectorAll(".shop__more[data-next-url]").forEach(button => {
                    button.disabled = false;
                    button.classList.remove("loading");
                });
            })
            .finally(() => {
                catalogLoading = false;
                observeCatalogAutoLoad();
                checkCatalogAutoLoadFallback();
            });
    }

    function checkCatalogAutoLoadFallback() {
        const loadMoreButton = document.querySelector(".shop__more[data-next-url]");

        if (!loadMoreButton || catalogLoading) {
            return;
        }

        const rect = loadMoreButton.getBoundingClientRect();
        const viewportHeight = window.innerHeight || document.documentElement.clientHeight;

        if (rect.top <= viewportHeight + getAutoLoadMargin()) {
            updateCatalog(loadMoreButton.dataset.nextUrl, "append");
        }
    }

    function bindCatalogAutoLoadFallback() {
        if (autoLoadFallbackBound) {
            return;
        }

        autoLoadFallbackBound = true;
        window.addEventListener("scroll", checkCatalogAutoLoadFallback, { passive: true });
        window.addEventListener("resize", checkCatalogAutoLoadFallback);
        window.addEventListener("orientationchange", checkCatalogAutoLoadFallback);
    }

    function observeCatalogAutoLoad() {
        const loadMoreButton = document.querySelector(".shop__more[data-next-url]");

        if (autoLoadObserver) {
            autoLoadObserver.disconnect();
            autoLoadObserver = null;
        }

        if (!loadMoreButton) {
            return;
        }

        bindCatalogAutoLoadFallback();

        if (!("IntersectionObserver" in window)) {
            checkCatalogAutoLoadFallback();
            return;
        }

        const margin = getAutoLoadMargin();

        autoLoadObserver = new IntersectionObserver(entries => {
            entries.forEach(entry => {
                if (!entry.isIntersecting || catalogLoading) {
                    return;
                }

                const button = entry.target;
                const nextUrl = button.dataset.nextUrl;

                if (!nextUrl) {
                    return;
                }

                autoLoadObserver.disconnect();
                updateCatalog(nextUrl, "append");
            });
        }, {
            root: null,
            rootMargin: margin + "px 0px",
            threshold: 0
        });

        autoLoadObserver.observe(loadMoreButton);
        checkCatalogAutoLoadFallback();
    }

    document.addEventListener("click", event => {
        const loadMoreButton = event.target.closest(".shop__more[data-next-url]");
        if (loadMoreButton) {
            event.preventDefault();
            updateCatalog(loadMoreButton.dataset.nextUrl, "append");
            return;
        }

        const pageLink = event.target.closest(".shop__pages-content a[href]");
        if (pageLink) {
            event.preventDefault();
            if (autoLoadObserver) {
                autoLoadObserver.disconnect();
            }
            updateCatalog(pageLink.href, "replace");
        }
    });

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", observeCatalogAutoLoad);
    } else {
        observeCatalogAutoLoad();
    }
})();

const headerTopMenu = document.querySelector('.header__top-menu');
const headerTopContainer = document.querySelector('.header__top');
const headerMenuInner = document.querySelector('.header__menu-inner');
let moved = false;
function handleResize() {
    if (window.innerWidth < 1000 && !moved) {
        if (headerTopMenu && headerMenuInner) {
            headerMenuInner.appendChild(headerTopMenu);
            moved = true;
        }
    } else if (window.innerWidth >= 1000 && moved) {
        if (headerTopMenu && headerTopContainer) {
            headerTopContainer.appendChild(headerTopMenu);
            moved = false;
        }
    }
}
handleResize();
window.addEventListener('resize', handleResize);

/* Блок прокрутки сторінки під БУДЬ-ЯКИМ попапом / шухлядою / оверлеєм (2026-12-10, правило групи).
   Не чіпляємось за кожен обробник відкриття/закриття: MutationObserver бачить зміну класу чи [hidden] і перераховує стан
   (мікрозадача — до перемальовки, тож без кадру «стрибка»). Стан = «чи відкрито хоч щось зі списку OPEN» + ручні ключі
   window.skScrollLock.lock(key)/unlock(key) — тож вкладені попапи (умови поверх входу, вхід поверх меню) не знімають блок
   передчасно. html.is-locked: overflow hidden на html і body, overscroll-behavior none; html.is-locked--gutter резервує
   місце смуги прокрутки (scrollbar-gutter: stable), щоб сторінка не з'їжджала. Стилі — features.css, блок 2026-12-10. */
(function () {
    var root = document.documentElement;
    // [селектор відкритого стану, media-умова або null]
    var OPEN = [
        ['.header__menu.active', null],                       // бургер-меню
        ['.userPopup.active', null],                          // вхід / OTP
        ['.busket.active', null],                             // шухляда кошика
        ['html.is-search-open', '(min-width: 1000px)'],       // пошук попапом (на телефоні — поле в шапці)
        ['body.search-open', null],                           // підказки пошуку з затемненням
        ['html.quick-open', null], ['.qo-modal.is-open', null], // «Купити в один клік»
        ['.plb.active', null],                                // лайтбокс галереї товару
        ['.shop__filters.active', '(max-width: 767px)'],      // шторка фільтрів (на ПК — панель у потоці)
        ['.sk-info-modal.is-open', null],                     // умови / політика поверх попапа
        ['.aboutModal:not([hidden])', null],                  // /o-nas — повний опис
        ['.userData.active', null],                           // кабінет: зміна телефону / пароля / пошти
        ['.sk-devnote:not([hidden])', null]                   // режим розробки: попап після замовлення
    ];
    var mqs = {};
    var manual = {};
    // ширина класичної смуги прокрутки платформи (0 — overlay-скролбари macOS/iOS/Android): міряємо пробником,
    // бо на момент блоку власний клас попапа (sk-lock, quick-open, welcome-lock…) уже міг сховати смугу сторінки
    var sbw = 0;
    function measure() {
        var probe = document.createElement('div');
        probe.style.cssText = 'position:absolute;top:-9999px;width:100px;height:100px;overflow:scroll;visibility:hidden';
        document.body.appendChild(probe);
        sbw = probe.offsetWidth - probe.clientWidth;
        probe.remove();
    }

    function isOpen() {
        for (var k in manual) { if (manual[k] > 0) return true; }
        for (var i = 0; i < OPEN.length; i++) {
            var m = OPEN[i][1];
            if (m && !(mqs[m] || (mqs[m] = window.matchMedia(m))).matches) continue;
            if (document.querySelector(OPEN[i][0])) return true;
        }
        return false;
    }
    function sync() {
        var locked = isOpen();
        var was = root.classList.contains('is-locked');
        if (locked === was) return;
        if (locked) {
            // резерв потрібен, лише коли смуга класична і сторінка справді прокручується
            root.classList.toggle('is-locked--gutter', sbw > 0 && root.scrollHeight > window.innerHeight);
            root.classList.add('is-locked');
        } else {
            root.classList.remove('is-locked', 'is-locked--gutter');
        }
    }
    window.skScrollLock = {
        lock: function (key) { key = key || 'manual'; manual[key] = (manual[key] || 0) + 1; sync(); },
        unlock: function (key) { key = key || 'manual'; if (manual[key] > 0) manual[key]--; sync(); },
        sync: sync
    };
    measure();
    new MutationObserver(sync).observe(root, { subtree: true, childList: true, attributes: true, attributeFilter: ['class', 'hidden'] });
    window.addEventListener('resize', sync);
    sync();
})();

/* Режим розробки (Налаштування → Сервер, config_dev_mode): попап «замовлення збережене, сайт у тестовому режимі».
   Розмітка — common/footer.twig ([data-dev-notice], лише коли режим увімкнено). Відкривається сам на checkout/success
   ([data-dev-notice-auto]) і з js/quick.js після успішного «Купити в один клік» — window.skDevNotice.open().
   Esc і клік по фону закривають, фокус — на кнопку «Зрозуміло», Tab крутиться всередині, після закриття фокус повертається. */
(function () {
    var modal = document.querySelector('[data-dev-notice]');
    if (!modal) return;

    var panel = modal.querySelector('.sk-devnote__panel');
    var okBtn = modal.querySelector('[data-dev-notice-ok]');
    var lastFocused = null;
    var closeTimer = 0;

    function isOpen() { return !modal.hidden; }

    function open() {
        window.clearTimeout(closeTimer);
        if (!isOpen()) lastFocused = document.activeElement;
        modal.hidden = false;
        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                modal.classList.add('is-open');
                if (okBtn) okBtn.focus();
            });
        });
    }

    function close() {
        if (!isOpen()) return;
        modal.classList.remove('is-open');
        closeTimer = window.setTimeout(function () {
            modal.hidden = true;
            if (lastFocused && typeof lastFocused.focus === 'function' && document.contains(lastFocused)) {
                lastFocused.focus();
            }
            lastFocused = null;
        }, 250);
    }

    Array.prototype.forEach.call(modal.querySelectorAll('[data-dev-notice-close]'), function (el) {
        el.addEventListener('click', close);
    });

    document.addEventListener('keydown', function (event) {
        if (!isOpen() || !modal.classList.contains('is-open')) return;

        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            close();
            return;
        }

        if (event.key === 'Tab') {
            var items = Array.prototype.filter.call(panel.querySelectorAll('a[href], button'), function (el) {
                return !el.disabled && el.offsetParent !== null;
            });
            if (!items.length) return;
            var first = items[0];
            var last = items[items.length - 1];

            if (event.shiftKey && (document.activeElement === first || !panel.contains(document.activeElement))) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && (document.activeElement === last || !panel.contains(document.activeElement))) {
                event.preventDefault();
                first.focus();
            }
        }
    });

    window.skDevNotice = { open: open, close: close, isOpen: isOpen };

    if (document.querySelector('[data-dev-notice-auto]')) open();
})();

/* Блокування прокрутки, поки відкрите меню-бургер або попап входу (клас sk-lock на <html>, стилі в features.css); загальний блок — skScrollLock вище */
function syncScrollLock() {
    var locked = !!document.querySelector('.header__menu.active, .userPopup.active');
    document.documentElement.classList.toggle('sk-lock', locked);
    if (window.skScrollLock) window.skScrollLock.sync();
}
window.shokeruSyncLock = syncScrollLock;

document.addEventListener('DOMContentLoaded', function() {
    const langSelectedAll = document.querySelectorAll('.header__lang-selected');
    langSelectedAll.forEach(langSelected => {
        const langBlock = langSelected.closest('.header__lang');
        langSelected.setAttribute('aria-expanded', 'false');
        langSelected.addEventListener('click', function(e) {
            e.preventDefault();
            langBlock.classList.toggle('active');
            langSelected.setAttribute('aria-expanded', langBlock.classList.contains('active') ? 'true' : 'false');
        });
        const closeLang = function () {
            langBlock.classList.remove('active');
            langSelected.setAttribute('aria-expanded', 'false');
        };
        document.addEventListener('click', function(e) {
            if (!langBlock.contains(e.target)) {
                closeLang();
            }
        });
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && langBlock.classList.contains('active')) {
                closeLang();
                langSelected.focus();
            }
        });
    });

    const openMenuBtn = document.querySelector('.menu-open');
    const closeMenuBtn = document.querySelector('.menu-close');
    const headerMenu = document.querySelector('.header__menu');
    // закрита панель не має потрапляти у Tab-порядок і до скрінрідера: inert + aria-hidden
    function setMenu(open) {
        headerMenu.classList.toggle('active', open);
        headerMenu.setAttribute('aria-hidden', open ? 'false' : 'true');
        if (open) { headerMenu.removeAttribute('inert'); } else { headerMenu.setAttribute('inert', ''); }
        openMenuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        syncScrollLock();
        if (open) {
            setTimeout(function () { closeMenuBtn.focus(); }, 50);
        } else if (document.activeElement && headerMenu.contains(document.activeElement)) {
            openMenuBtn.focus();
        }
    }
    window.shokeruCloseMenu = function () { if (headerMenu.classList.contains('active')) setMenu(false); };
    openMenuBtn.addEventListener('click', () => setMenu(true));
    closeMenuBtn.addEventListener('click', () => setMenu(false));
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && headerMenu.classList.contains('active')) setMenu(false);
    });
    // посилання меню на цій самій сторінці (якір) теж закривають панель
    headerMenu.addEventListener('click', (e) => {
        const link = e.target.closest('a[href]');
        if (link && link.getAttribute('href').charAt(0) === '#') setMenu(false);
    });

    const loginOpen = document.querySelectorAll('.header__login');
    const loginClose = document.querySelector('.userPopup__close');
    const userPopup = document.querySelector('.userPopup');
    let popupReturnFocus = null;

    // попап входу: role=dialog, inert поки закритий, Esc, фокус-пастка, повернення фокуса, блок прокрутки
    function popupFocusables() {
        return Array.prototype.slice.call(userPopup.querySelectorAll('a[href], button, input, select, textarea, [tabindex]:not([tabindex="-1"])')).filter(function (el) {
            return !el.disabled && !el.hidden && el.type !== 'hidden' && el.getClientRects().length > 0 && !el.closest('[hidden]');
        });
    }
    function openPopup() {
        popupReturnFocus = document.activeElement;
        userPopup.classList.add('active');
        userPopup.removeAttribute('inert');
        userPopup.setAttribute('aria-hidden', 'false');
        syncScrollLock();
        setTimeout(function () {
            const first = userPopup.querySelector('.userPopup__result.active input:not([type="hidden"])') || userPopup.querySelector('.userPopup__close');
            if (first) first.focus();
        }, 80);
    }
    function closePopup() {
        const was = userPopup.classList.contains('active');
        userPopup.classList.remove('active');
        userPopup.setAttribute('inert', '');
        userPopup.setAttribute('aria-hidden', 'true');
        syncScrollLock();
        if (was && popupReturnFocus && popupReturnFocus.focus && document.contains(popupReturnFocus)) popupReturnFocus.focus();
        popupReturnFocus = null;
    }
    window.shokeruPopup = { open: openPopup, close: closePopup };
    document.addEventListener('keydown', (e) => {
        if (!userPopup.classList.contains('active')) return;
        if (document.querySelector('.sk-info-modal.is-open')) return;
        if (e.key === 'Escape') {
            // Esc спершу закриває підказку країн телефону, якщо вона відкрита
            if (document.querySelector('.iti__dropdown-content:not(.iti__hide)')) return;
            e.preventDefault();
            closePopup();
        } else if (e.key === 'Tab') {
            const list = popupFocusables();
            if (!list.length) return;
            const first = list[0];
            const last = list[list.length - 1];
            if (e.shiftKey && (document.activeElement === first || !userPopup.contains(document.activeElement))) { e.preventDefault(); last.focus(); }
            else if (!e.shiftKey && (document.activeElement === last || !userPopup.contains(document.activeElement))) { e.preventDefault(); first.focus(); }
        }
    });
    loginOpen.forEach(element => {
        element.addEventListener('click', () => {
            const fromMenu = headerMenu.classList.contains('active');
            if (fromMenu) {
                window.shokeruCloseMenu();
                popupReturnFocus = null;
            }
            openPopup();
            if (fromMenu) popupReturnFocus = openMenuBtn;
        });
    });
    loginClose.addEventListener('click', closePopup);
    const forgotPasswordLink = document.querySelector('.userPopup__form-forgot');
    const passwordRecoverySection = document.querySelector('section[data-userData="password-recovery"]');
    if (forgotPasswordLink && passwordRecoverySection) {
        forgotPasswordLink.addEventListener('click', function(event) {
            event.preventDefault();
            closePopup();
            passwordRecoverySection.classList.add('active');
        });
    }

    const closeButtons = document.querySelectorAll('.userData__close');
    closeButtons.forEach(button => {
        button.addEventListener('click', function() {
            const parentUserData = this.closest('[data-userData]');
            if (parentUserData) {
                parentUserData.classList.remove('active');
            }
        });
    });


    const userPopuBtn = document.querySelectorAll('.userPopup__btn');
    const userPopuResult = document.querySelectorAll('.userPopup__result');
    const userPopypSelect = document.querySelector('.userPopup__select');

    userPopuBtn.forEach(button => {
        button.addEventListener('click', () => {
            userPopuBtn.forEach(btn => btn.classList.remove('active'));
            button.classList.add('active');
            userPopuResult.forEach(result => result.classList.remove('active'));
            const targetResult = document.querySelector(`.userPopup__result[data-userPopup-result="${button.dataset.userpopupSelect}"]`);
            targetResult.classList.add('active');
            if (button.dataset.userpopupSelect === 'login') {
                userPopypSelect.classList.add('userPopup__select-login');
            } else {
                userPopypSelect.classList.remove('userPopup__select-login');
            }
        });
    });


    const showPasswordButtons = document.querySelectorAll('.form-show-password');
    showPasswordButtons.forEach(button => {
        button.addEventListener('click', () => {
            const passwordInput = button.nextElementSibling;
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                button.classList.add('showed');
            } else {
                passwordInput.type = 'password';
                button.classList.remove('showed');
            }
        });
    });

    const searchBtn = document.querySelector('.header__search-open');
    const searchBlock = document.querySelector('.header__search');
    if (searchBtn && searchBlock) {
        const searchInput = searchBlock.querySelector('.header__search-input');
        const setSearch = function (open) {
            searchBlock.classList.toggle('active', open);
            // на десктопі пошук — попап поверх сторінки (features.css «пошук попапом»): клас на <html> вмикає оверлей
            document.documentElement.classList.toggle('is-search-open', open);
            searchBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
            // фокус у поле одразу в обробнику кліку — інакше iOS не покаже клавіатуру
            if (open && searchInput) searchInput.focus();
        };
        searchBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            setSearch(!searchBlock.classList.contains('active'));
        });
        searchBlock.addEventListener('click', function (e) {
            e.stopPropagation();
        });
        // підказки лежать поза формою: клік по них не має ховати поле
        const searchWrap = document.getElementById('smart-search');
        document.addEventListener('click', function (e) {
            // клік по затемненню попапа (сам wrap, не його вміст) теж закриває
            if (!searchWrap || !searchWrap.contains(e.target) || e.target === searchWrap) setSearch(false);
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && searchBlock.classList.contains('active')) {
                setSearch(false);
                searchBtn.focus();
            }
        });
    }

    // кошик у шапці пульсує, поки в ньому є товар: лічильник міняє ajax (common.js), тому стежимо за самим числом
    document.querySelectorAll('.header__cart').forEach(function (btn) {
        const count = btn.querySelector('span');
        if (!count) return;
        const sync = function () { btn.classList.toggle('has-items', parseInt(count.textContent, 10) > 0); };
        sync();
        new MutationObserver(sync).observe(count, { childList: true, characterData: true, subtree: true });
    });

    // кошик-шухляда: вміст #cart перезавантажується ajax-ом (#cart > *), тому обробники делеговані й шукають вузли наживо
    const busket = document.querySelector('.busket');
    const busketOpenButton = document.querySelector('.cart-open');
    function setBusket(open) {
        if (!busket) return;
        busket.classList.toggle('active', open);
        if (busketOpenButton) {
            busketOpenButton.classList.toggle('opened', open);
            busketOpenButton.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
    }
    if (busket && busketOpenButton) {
        busketOpenButton.addEventListener('click', (event) => {
            event.stopPropagation();
            setBusket(!busket.classList.contains('active'));
        });
        document.addEventListener('click', (event) => {
            if (!busket.classList.contains('active')) return;
            if (event.target.closest('.busket__close')) { setBusket(false); return; }
            // кнопки +/− і «видалити» перемальовують шухляду — клік по вже відʼєднаному вузлу не вважаємо зовнішнім
            if (!event.target.isConnected) return;
            if (!event.target.closest('.busket__inner') && !event.target.closest('.cart-open') && !event.target.closest('.sk-toast')) setBusket(false);
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && busket.classList.contains('active')) {
                setBusket(false);
                busketOpenButton.focus();
            }
        });
        // кількість у шухляді: − / + (мінімум 1, видалення — окремою кнопкою)
        busket.addEventListener('click', (event) => {
            const btn = event.target.closest('.busket__qty-btn');
            if (!btn || btn.disabled || typeof cart === 'undefined') return;
            const box = btn.closest('[data-cart-qty]');
            const next = parseInt(box.dataset.qty, 10) + parseInt(btn.dataset.qtyStep, 10);
            if (next < 1) return;
            box.querySelectorAll('.busket__qty-btn').forEach(b => { b.disabled = true; });
            cart.update(box.dataset.cartId, next);
        });
    }

    // блок прокрутки й фокус-менеджмент, коли панелі відкривають інші скрипти (common.js openThemeCart, features.js)
    if ('MutationObserver' in window) {
        const watch = new MutationObserver(function (list) {
            syncScrollLock();
            list.forEach(function (m) {
                if (m.target === busket && busket.classList.contains('active') && !busket.contains(document.activeElement)) {
                    const close = busket.querySelector('.busket__close');
                    if (close && close.offsetParent !== null) close.focus();
                }
            });
        });
        [document.querySelector('.header__menu'), document.querySelector('.userPopup'), busket].forEach(function (el) {
            if (el) watch.observe(el, { attributes: true, attributeFilter: ['class'] });
        });
    }
    syncScrollLock();
});


document.addEventListener("DOMContentLoaded", function () {
    if (typeof Swiper !== "undefined") {
        // усі слайдери гортаються трекпадом: лише горизонтальний жест, вертикальний скрол сторінки не чіпаємо
        if (Swiper.extendDefaults) {
            Swiper.extendDefaults({ mousewheel: { forceToAxis: true, thresholdDelta: 10, releaseOnEdges: true } });
        }

        // героя нема поза головною: Swiper без елемента повертає «порожній» інстанс з el-рядком, далі .querySelectorAll падав
        // і зупиняв увесь скрипт — слайдери товарів («Підібрано для вас» на картці) лишались неініціалізованими (картка на всю ширину)
        const heroEl = document.querySelector(".hero__slider");
        let heroSwiper = heroEl ? new Swiper(heroEl, {
            loop: false,
            spaceBetween: 0,
            slidesPerView: 1,
            allowTouchMove: true,
            navigation: {
                nextEl: ".hero__slider-next",
                prevEl: ".hero__slider-prev",
            },
            pagination: {
                el: ".hero__slider-pagination",
                clickable: true,
            },
            mousewheel: { forceToAxis: true, releaseOnEdges: true },
        }) : null;

        // Індикатор завантаження hero (slideshow.twig [data-hero-spinner], стилі features.css): кільце на активному слайді,
        // поки його видиме відео (ПК/телефон — різні <video>) не готове грати; ховається на playing/canplay/loadeddata/error
        // і запобіжником за 6 с. Відтворення не чіпаємо.
        if (heroSwiper && heroSwiper.el && heroSwiper.slides) {
            var spinTimer = 0;

            var heroActiveSlide = function () {
                return heroSwiper.slides[heroSwiper.activeIndex] || null;
            };

            var heroVisibleVideo = function (slide) {
                var found = null;

                slide.querySelectorAll("video").forEach(function (v) { if (!found && v.offsetParent !== null) found = v; });

                return found;
            };

            var hideHeroSpinner = function () {
                window.clearTimeout(spinTimer);
                heroSwiper.el.querySelectorAll("[data-hero-spinner]").forEach(function (s) { s.hidden = true; });
            };

            var syncHeroSpinner = function () {
                hideHeroSpinner();

                var slide = heroActiveSlide();
                var spinner = slide && slide.querySelector("[data-hero-spinner]");
                var video = slide && heroVisibleVideo(slide);

                // без src (ще не призначений playActive) нічого не вантажиться — кільце не показуємо
                if (!spinner || !video || !video.getAttribute("src") || video.error || video.readyState >= 3) return;

                spinner.hidden = false;
                spinTimer = window.setTimeout(hideHeroSpinner, 6000);
            };

            var isHeroActiveVideo = function (v) {
                return v.offsetParent !== null && v.closest(".swiper-slide") === heroActiveSlide();
            };

            heroSwiper.el.querySelectorAll("video").forEach(function (v) {
                ["playing", "canplay", "loadeddata", "error"].forEach(function (name) {
                    v.addEventListener(name, function () { if (isHeroActiveVideo(v)) hideHeroSpinner(); });
                });
                ["waiting", "stalled"].forEach(function (name) {
                    v.addEventListener(name, function () { if (v.readyState < 3 && isHeroActiveVideo(v)) syncHeroSpinner(); });
                });
            });

            heroSwiper.on("slideChange", syncHeroSpinner);
            heroSwiper.on("slideChangeTransitionEnd", syncHeroSpinner);
            syncHeroSpinner();

            // Відтворення hero: у розмітці відео без src/autoplay (slideshow.twig data-src), грає лише видиме відео
            // активного слайда. src ставимо з preload="metadata", і лише за ~800 мс preload="auto" + play() — так ролик,
            // який welcome-прелоадер уже поклав у HTTP-кеш, береться з кешу, а не качається вдруге. Поки зверху
            // вітальний екран (body.welcome-behind) — не стартуємо; features.js після закриття шле welcome:closed.
            var heroReduced = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
            var heroPlayTimer = 0;
            var heroPending = null; // відео, що чекає на metadata→auto

            var heroPlay = function (v) {
                var p = v.play();
                if (p && p.catch) p.catch(function () {});
            };

            var playActive = function () {
                if (heroReduced || document.body.classList.contains("welcome-behind")) return;

                var slide = heroActiveSlide();
                var video = slide && heroVisibleVideo(slide);

                heroSwiper.el.querySelectorAll("video").forEach(function (v) {
                    if (v === video) return;
                    if (!v.paused) v.pause();
                    if (v.getAttribute("src") && v.currentTime > 0) v.currentTime = 0;
                });

                // те саме відео вже чекає на свій таймер (slideChange → slideChangeTransitionEnd) — не зриваємо
                if (video && video === heroPending) return;

                window.clearTimeout(heroPlayTimer);
                heroPending = null;

                if (!video) return;

                if (video.getAttribute("src")) { syncHeroSpinner(); heroPlay(video); return; }

                video.preload = "metadata";
                video.src = video.getAttribute("data-src") || "";
                syncHeroSpinner();

                heroPending = video;
                heroPlayTimer = window.setTimeout(function () {
                    heroPending = null;
                    if (!isHeroActiveVideo(video)) return;
                    video.preload = "auto";
                    heroPlay(video);
                }, 800);
            };

            heroSwiper.on("slideChange", playActive);
            heroSwiper.on("slideChangeTransitionEnd", playActive);
            document.addEventListener("welcome:closed", playActive, { once: true });

            // перетин брейкпоінта (767px) міняє видиме відео ПК/телефон
            if (window.matchMedia) {
                var heroMq = window.matchMedia("(max-width: 767px)");
                if (heroMq.addEventListener) heroMq.addEventListener("change", playActive);
                else if (heroMq.addListener) heroMq.addListener(playActive);
            }

            playActive();
        }

        document.querySelectorAll(".productSlider__slider").forEach(function (sliderEl) {
            var slideCount = sliderEl.querySelectorAll(".swiper-slide").length;
            var scope = sliderEl.closest(".productSlider") || document;

            // "Товари з цієї статті" (блог) — по 2 товари; решта слайдерів — до 4
            var isBlog = scope.classList && scope.classList.contains("bp-products");
            var maxPerView = isBlog ? 2 : 4;

            var breakpoints = isBlog
                ? {
                    768:  { spaceBetween: 20, slidesPerView: 2 },
                    1280: { spaceBetween: 24, slidesPerView: 2 },
                }
                : {
                    768:  { spaceBetween: 20, slidesPerView: 2 },
                    1000: { spaceBetween: 20, slidesPerView: 3 },
                    1280: { spaceBetween: 24, slidesPerView: 4 },
                };

            // крапки під слайдером — лише на телефоні (на ПК — прямокутні стрілки), CSS у features.css
            var dots = scope.querySelector(".productSlider__dots");
            if (!dots) {
                dots = document.createElement("div");
                dots.className = "productSlider__dots";
                sliderEl.insertAdjacentElement("afterend", dots);
            }

            new Swiper(sliderEl, {
                // loop лише коли слайдів більше за максимум на екран (інакше swiper ламається)
                loop: slideCount > maxPerView,
                watchOverflow: true,            // вимикає слайдер/навігацію, якщо все вміщається
                centerInsufficientSlides: true, // центрує, коли слайдів мало (напр. 1 товар)
                spaceBetween: 12,
                slidesPerView: 2,               // моб: по 2 мінікартки
                allowTouchMove: true,
                navigation: {
                    nextEl: scope.querySelector(".productSlider-next"),
                    prevEl: scope.querySelector(".productSlider-prev"),
                },
                pagination: { el: dots, clickable: true },
                mousewheel: { forceToAxis: true, releaseOnEdges: true },
                breakpoints: breakpoints,
            });
        });

        // safemode: ініт по кожній секції окремо, з прив'язкою контент↔зображення
        document.querySelectorAll(".safemode").forEach(function (section) {
            var contentEl = section.querySelector(".safemode__slider");
            if (!contentEl) return;
            var sm = new Swiper(contentEl, {
                loop: false,
                spaceBetween: 10,
                slidesPerView: 1,
                allowTouchMove: true,
                navigation: {
                    nextEl: section.querySelector(".safemode__slider-next"),
                    prevEl: section.querySelector(".safemode__slider-prev"),
                },
                pagination: {
                    el: section.querySelector(".safemode__slider-pagination"),
                    clickable: true,
                },
                mousewheel: { forceToAxis: true, releaseOnEdges: true },
            });
            var imageEl = section.querySelector(".safemode__image-slider");
            if (imageEl) {
                var img = new Swiper(imageEl, {
                    loop: false,
                    spaceBetween: 10,
                    slidesPerView: 1,
                    allowTouchMove: true,
                });
                if (sm && img && sm.controller && img.controller) {
                    sm.controller.control = img;
                    img.controller.control = sm;
                }
            }
        });

        if (document.querySelector(".safeImage__slider")) {
            new Swiper(".safeImage__slider", {
                loop: true,
                spaceBetween: 0,
                slidesPerView: 1.5,
                allowTouchMove: true,
                centeredSlides: true,
                autoplay: { delay: 2500, disableOnInteraction: false, pauseOnMouseEnter: true },
                speed: 700,
                mousewheel: { forceToAxis: true, releaseOnEdges: true },
                breakpoints: {
                    768: {
                        slidesPerView: 2,
                    },
                    1000: {
                        slidesPerView: 3,
                    },
                },
            });
        }
    }

});


resizeHeight()
function resizeHeight(){
  let vh = window.innerHeight * 0.01;
  document.documentElement.style.setProperty('--vh', `${vh}px`);
}
window.addEventListener('resize', () => {
  resizeHeight()
});





// FAQ-акордеон (обробник один — у модулі faq.twig скрипта нема, інакше подвійний клік закривав би відкриту відповідь)
document.querySelectorAll('.faq__item-title').forEach(title => {
    title.setAttribute('role', 'button');
    title.setAttribute('tabindex', '0');
    title.setAttribute('aria-expanded', 'false');
    const toggle = () => {
        const item = title.closest('.faq__item');
        const isActive = item.classList.contains('active');
        document.querySelectorAll('.faq__item').forEach(i => {
            i.classList.remove('active');
            const t = i.querySelector('.faq__item-title');
            if (t) t.setAttribute('aria-expanded', 'false');
        });
        if (!isActive) {
            item.classList.add('active');
            title.setAttribute('aria-expanded', 'true');
        }
    };
    title.addEventListener('click', toggle);
    title.addEventListener('keydown', e => {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            toggle();
        }
    });
});

// зелений прогрес-бар прокрутки (глобально)
(function () {
    var bar = document.getElementById('page-progress');
    if (!bar) return;
    function upd() {
        var h = document.documentElement;
        var max = (h.scrollHeight - h.clientHeight) || 1;
        bar.style.width = Math.min(100, (h.scrollTop / max) * 100) + '%';
    }
    upd();
    window.addEventListener('scroll', upd, { passive: true });
    window.addEventListener('resize', upd, { passive: true });
})();

/* shokeru-ua-phone-mask: єдина маска українського номера для всіх полів телефону */
(function () {
    function formatUA(raw) {
        var d = (raw || '').replace(/\D/g, '');
        if (d.indexOf('380') === 0) d = d.slice(3);
        else if (d.indexOf('80') === 0) d = d.slice(2);
        else if (d.indexOf('0') === 0) d = d.slice(1);
        d = d.slice(0, 9);
        if (!d) return '';
        var out = '+38 (0' + d.slice(0, 2);
        if (d.length >= 2) out += ')';
        if (d.length > 2) out += ' ' + d.slice(2, 5);
        if (d.length > 5) out += '-' + d.slice(5, 7);
        if (d.length > 7) out += '-' + d.slice(7, 9);
        return out;
    }

    function bind(input) {
        if (input.dataset.uaPhone || input.hasAttribute('data-phone-input')) return;
        input.dataset.uaPhone = '1';
        input.setAttribute('inputmode', 'tel');
        if (!input.getAttribute('placeholder')) input.setAttribute('placeholder', '+38 (0__) ___-__-__');

        input.addEventListener('input', function () {
            input.value = formatUA(input.value);
        });
        input.addEventListener('focus', function () {
            if (!input.value) input.value = '+38 (0';
        });
        input.addEventListener('blur', function () {
            if (input.value === '+38 (0' || input.value === '+38 (') input.value = '';
        });
        // якщо вже є значення — відформатувати
        if (input.value) input.value = formatUA(input.value);
    }

    function scan(root) {
        var nodes = (root || document).querySelectorAll('input[name="telephone"], input[name="phone"], input[type="tel"]');
        nodes.forEach(function (el) {
            if (el.readOnly || el.disabled) return;
            if (el.name === 'code') return;
            bind(el);
        });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { scan(document); });
    else scan(document);

    // поля в попапах, що зʼявляються динамічно
    document.addEventListener('focusin', function (e) {
        var t = e.target;
        if (t && t.matches && t.matches('input[name="telephone"], input[name="phone"], input[type="tel"]') && !t.readOnly && !t.dataset.uaPhone) {
            bind(t);
        }
    });
})();
