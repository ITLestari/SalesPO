import { liveQuery } from 'dexie';
import { onScopeDispose, shallowRef, watch } from 'vue';
import type { Ref } from 'vue';

/**
 * Query IndexedDB (Dexie) yang reaktif: hasil diperbarui otomatis saat data berubah,
 * termasuk perubahan dari tab lain atau dari sinkronisasi latar belakang.
 */
export function useLiveQuery<T>(
    querier: () => T | Promise<T>,
    deps: () => unknown = () => null,
    initial?: T,
): Ref<T | undefined> {
    const value = shallowRef<T | undefined>(initial);
    let subscription: { unsubscribe(): void } | null = null;

    const subscribe = () => {
        subscription?.unsubscribe();
        subscription = liveQuery(querier).subscribe({
            next: (result) => {
                value.value = result;
            },
            error: (error: unknown) => {
                console.error(error);
            },
        });
    };

    watch(deps, subscribe, { immediate: true });
    onScopeDispose(() => subscription?.unsubscribe());

    return value;
}
