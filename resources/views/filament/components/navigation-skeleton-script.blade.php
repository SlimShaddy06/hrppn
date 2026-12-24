<script data-navigate-once>
(() => {
    if (window.__hrppnSkeletonInitialized) {
        return;
    }
    window.__hrppnSkeletonInitialized = true;

    const root = document.documentElement;
    const CLASS_NAME = 'hrppn-is-navigating';
    const SHOW_DELAY_MS = 120;
    let delayTimer = null;
    let safetyTimer = null;

    const showSkeleton = () => {
        if (delayTimer) {
            clearTimeout(delayTimer);
        }
        if (safetyTimer) {
            clearTimeout(safetyTimer);
        }
        delayTimer = window.setTimeout(() => {
            delayTimer = null;
            root.classList.add(CLASS_NAME);
        }, SHOW_DELAY_MS);

        safetyTimer = window.setTimeout(() => {
            hideSkeleton();
        }, 15000);
    };

    const hideSkeleton = () => {
        if (delayTimer) {
            clearTimeout(delayTimer);
            delayTimer = null;
        }
        if (safetyTimer) {
            clearTimeout(safetyTimer);
            safetyTimer = null;
        }
        root.classList.remove(CLASS_NAME);
    };

    const isDownloadOrFilePath = (pathname) => {
        return /\/(download|pdf|zip|excel|print|receipt|attachment|document|epf-ecaruman|perkeso-assist|lhdn-cp39|borang-ea|salary-confirmation)(\/|$)/i.test(pathname);
    };

    document.addEventListener('livewire:navigate', (event) => {
        const dest = event?.detail?.url;
        if (dest && dest.href === window.location.href) {
            return;
        }
        if (dest && dest.pathname === window.location.pathname && dest.search === window.location.search && dest.hash) {
            return;
        }
        showSkeleton();
    });

    document.addEventListener('livewire:navigating', hideSkeleton);
    document.addEventListener('livewire:navigated', hideSkeleton);
    window.addEventListener('pageshow', hideSkeleton);
    window.addEventListener('popstate', () => {
        window.setTimeout(hideSkeleton, 50);
    });

    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        const anchor = event.target instanceof Element ? event.target.closest('a[href]') : null;
        if (!anchor) {
            return;
        }

        if (
            anchor.hasAttribute('wire:navigate') ||
            anchor.hasAttribute('wire:navigate.hover') ||
            anchor.hasAttribute('download') ||
            anchor.getAttribute('target') === '_blank'
        ) {
            return;
        }

        const rawHref = anchor.getAttribute('href') || '';
        if (!rawHref || rawHref.startsWith('#') || rawHref.startsWith('mailto:') || rawHref.startsWith('tel:') || rawHref.startsWith('javascript:')) {
            return;
        }

        try {
            const url = new URL(anchor.href, window.location.origin);
            if (url.origin !== window.location.origin) {
                return;
            }
            if (url.pathname === window.location.pathname && url.search === window.location.search && url.hash) {
                return;
            }
            if (isDownloadOrFilePath(url.pathname)) {
                return;
            }
            showSkeleton();
        } catch (_) {
            // Ignore malformed URLs
        }
    });
})();
</script>
