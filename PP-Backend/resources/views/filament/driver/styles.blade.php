{{-- The portal is used on phones, so its menu is a tab bar within reach of a thumb instead of a drawer. --}}
<style>
    .fi-panel-driver {
        --driver-tab-bar: 4rem;
    }

    .driver-map {
        display: block;
        width: 100%;
        height: 16rem;
        margin-bottom: 0.5rem;
        border: 0;
        border-radius: 0.75rem;
        background: var(--gray-100);
    }

    .driver-hint {
        font-size: 0.875rem;
        color: var(--gray-500);
    }

    .driver-tab-bar {
        display: none;
    }

    /* the lists are cards of their own, so they don't need a frame around them */
    .fi-panel-driver .fi-ta-ctn:has(.fi-ta-content-grid) {
        background: transparent;
        box-shadow: none;
    }

    .fi-panel-driver .fi-ta-content-grid {
        padding: 0.125rem !important;
    }

    .fi-panel-driver .fi-ta-ctn:has(.fi-ta-content-grid) > .fi-pagination {
        border-top: 0;
    }

    .fi-panel-driver .fi-ta-record .fi-ta-actions {
        display: grid;
        grid-auto-columns: 1fr;
        grid-auto-flow: column;
    }

    @media (max-width: 1023px) {
        .fi-panel-driver .fi-topbar-open-sidebar-btn,
        .fi-panel-driver .fi-topbar-close-sidebar-btn {
            display: none !important;
        }

        .fi-panel-driver .fi-topbar-start {
            display: flex;
        }

        .fi-panel-driver .fi-main {
            padding-bottom: calc(var(--driver-tab-bar) + env(safe-area-inset-bottom));
        }

        .fi-panel-driver .fi-main:has(.driver-steps) {
            padding-bottom: calc(var(--driver-tab-bar) + 4rem + env(safe-area-inset-bottom));
        }

        .driver-steps .fi-ac {
            position: fixed;
            inset: auto 0 calc(var(--driver-tab-bar) + env(safe-area-inset-bottom));
            z-index: 10;
            padding: 0.75rem 1rem;
            background: white;
            border-top: 1px solid var(--gray-200);
        }

        .dark .driver-steps .fi-ac {
            background: var(--gray-900);
            border-top-color: rgb(255 255 255 / 0.1);
        }

        .fi-panel-driver .fi-modal-footer-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(8rem, 1fr));
        }

        .driver-tab-bar {
            position: fixed;
            inset: auto 0 0;
            z-index: 20;
            display: flex;
            height: calc(var(--driver-tab-bar) + env(safe-area-inset-bottom));
            padding-bottom: env(safe-area-inset-bottom);
            background: white;
            border-top: 1px solid var(--gray-200);
        }

        .driver-tab {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 0.125rem;
            font-size: 0.75rem;
            font-weight: 500;
            color: var(--gray-500);
        }

        .driver-tab svg {
            width: 1.5rem;
            height: 1.5rem;
        }

        .driver-tab-active {
            color: var(--primary-600);
        }

        .driver-tab-icon {
            position: relative;
        }

        .driver-tab-badge {
            position: absolute;
            top: -0.375rem;
            inset-inline-start: 0.875rem;
            min-width: 1.125rem;
            padding: 0 0.25rem;
            border-radius: 9999px;
            background: var(--danger-600);
            color: white;
            font-size: 0.6875rem;
            font-weight: 600;
            line-height: 1.125rem;
            text-align: center;
        }

        .dark .driver-tab-bar {
            background: var(--gray-900);
            border-top-color: rgb(255 255 255 / 0.1);
        }

        .dark .driver-tab {
            color: var(--gray-400);
        }

        .dark .driver-tab-active {
            color: var(--primary-400);
        }
    }
</style>
