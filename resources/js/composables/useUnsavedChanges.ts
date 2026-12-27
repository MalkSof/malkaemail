import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, ref } from 'vue';
import { t } from '@/lib/i18n';

/** Asks before leaving a page with changes that were not saved. */
export function useUnsavedChanges() {
    const unsaved = ref(false);
    const beforeUnload = (event: BeforeUnloadEvent) => {
        if (unsaved.value) {
            event.preventDefault();
        }
    };
    const stop = router.on('before', ({ detail: { visit } }) => {
        if (unsaved.value && visit.method === 'get' && !visit.prefetch) {
            return window.confirm(
                t('You have unsaved changes. Leave without saving?'),
            );
        }
    });

    window.addEventListener('beforeunload', beforeUnload);
    onBeforeUnmount(() => {
        window.removeEventListener('beforeunload', beforeUnload);
        stop();
    });

    return unsaved;
}
