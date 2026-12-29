<template>
    <teleport to="body">
        <div role="status" class="pointer-events-none fixed inset-x-0 bottom-16 z-[60] flex flex-col items-center gap-2 px-4">
            <div
                v-for="toast in floor.toasts"
                :key="toast.id"
                class="rounded-2xl border bg-slate-900 px-4 py-2.5 text-sm shadow-2xl"
                :class="{
                    ok: 'border-emerald-500/40 text-emerald-200',
                    info: 'border-slate-700 text-slate-200',
                    error: 'border-rose-500/40 text-rose-200',
                }[toast.tone]"
            >
                {{ toast.text }}
            </div>
        </div>
    </teleport>
</template>

<script setup>
import { useFloorStore } from '../stores/useFloorStore'

const floor = useFloorStore()
</script>
