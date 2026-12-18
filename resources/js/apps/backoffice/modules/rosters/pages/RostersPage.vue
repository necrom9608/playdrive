<template>
    <div class="space-y-6">
        <div>
            <h1 class="text-3xl font-bold text-white">Uurroosters</h1>
            <p class="mt-2 text-slate-400">
                Beheer rollen, stel per seizoen het algemene rooster met shift-slots in, en plan daarna per week wie welke shift doet.
            </p>
        </div>

        <div v-if="error" class="rounded-2xl border border-rose-500/30 bg-rose-500/10 px-5 py-4 text-sm text-rose-200">{{ error }}</div>
        <div v-if="success" class="rounded-2xl border border-emerald-500/30 bg-emerald-500/10 px-5 py-4 text-sm text-emerald-200">{{ success }}</div>

        <!-- Tabs -->
        <div class="flex gap-1 rounded-2xl border border-slate-800 bg-slate-900 p-1 w-fit">
            <button
                v-for="tab in tabs"
                :key="tab.key"
                type="button"
                class="rounded-xl px-4 py-2 text-sm font-medium transition"
                :class="activeTab === tab.key ? 'bg-slate-700 text-white' : 'text-slate-400 hover:text-slate-200'"
                @click="activeTab = tab.key"
            >
                {{ tab.label }}
                <span
                    v-if="tab.key === 'leave' && leavePendingCount > 0"
                    class="ml-1.5 inline-flex min-w-[18px] items-center justify-center rounded-full bg-amber-500/90 px-1.5 text-[11px] font-bold text-slate-950"
                >{{ leavePendingCount }}</span>
            </button>
        </div>

        <!-- ============================================================ -->
        <!--  TAB: Rollen                                                  -->
        <!-- ============================================================ -->
        <div v-if="activeTab === 'roles'" class="space-y-4">
            <div class="flex justify-end">
                <button type="button" class="rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-blue-500" @click="openNewRole">Rol toevoegen</button>
            </div>

            <div v-if="loading" class="py-8 text-center text-sm text-slate-400">Laden...</div>

            <div v-else-if="roles.length === 0" class="rounded-2xl border border-slate-800 bg-slate-900 p-8 text-center text-sm text-slate-400">
                Nog geen rollen. Voeg er een toe (bv. Bar, Onthaal, VR-zone).
            </div>

            <div v-else class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                <button
                    v-for="role in roles"
                    :key="role.id"
                    type="button"
                    class="flex items-center gap-3 rounded-2xl border border-slate-800 bg-slate-900 px-4 py-3 text-left transition hover:border-slate-600"
                    @click="openEditRole(role)"
                >
                    <span class="h-4 w-4 flex-shrink-0 rounded-full" :style="{ backgroundColor: role.color || '#64748b' }" />
                    <span class="font-medium text-white">{{ role.name }}</span>
                    <span v-if="!role.is_active" class="ml-auto rounded-full bg-slate-800 px-2 py-0.5 text-xs text-slate-400">inactief</span>
                </button>
            </div>
        </div>

        <!-- ============================================================ -->
        <!--  TAB: Algemeen rooster (slots)                                -->
        <!-- ============================================================ -->
        <div v-if="activeTab === 'template'" class="space-y-5">
            <div class="flex flex-wrap items-center gap-3">
                <label class="text-sm font-medium text-slate-300">Seizoen</label>
                <select v-model="selectedSeason" class="rounded-xl border border-slate-700 bg-slate-950 px-4 py-2.5 text-sm text-white outline-none focus:border-sky-500" @change="loadSlots">
                    <option v-for="sk in seasonOptions" :key="sk" :value="sk">{{ seasonLabel(sk) }}</option>
                </select>
                <span class="text-xs text-slate-500">{{ seasonRange(selectedSeason) }}</span>
            </div>

            <div v-if="slotsLoading" class="py-8 text-center text-sm text-slate-400">Laden...</div>

            <div v-else class="grid gap-4 lg:grid-cols-2 xl:grid-cols-3">
                <section v-for="wd in weekdays" :key="wd.value" class="rounded-3xl border border-slate-800 bg-slate-900/80 p-5">
                    <div class="mb-3 flex items-center justify-between">
                        <h2 class="text-base font-semibold text-white">{{ wd.label }}</h2>
                        <button type="button" class="rounded-lg border border-slate-700 px-2.5 py-1 text-xs font-semibold text-slate-300 transition hover:bg-slate-800" @click="openNewSlot(wd.value)">+ Slot</button>
                    </div>
                    <div v-if="slotOpening[wd.value]" class="mb-3 rounded-lg px-2 py-1 text-[11px]" :class="slotOpening[wd.value].is_open ? 'bg-emerald-500/10 text-emerald-300' : 'bg-slate-800/70 text-slate-400'">
                        <template v-if="slotOpening[wd.value].is_open">Open {{ slotOpening[wd.value].from }}–{{ slotOpening[wd.value].until }}</template>
                        <template v-else>Gesloten volgens openingsuren</template>
                    </div>

                    <p v-if="slotsForDay(wd.value).length === 0" class="py-2 text-xs text-slate-500">Vrij — geen slots.</p>

                    <button
                        v-for="slot in slotsForDay(wd.value)"
                        :key="slot.id"
                        type="button"
                        class="mb-2 block w-full rounded-xl border border-slate-800 bg-slate-950/60 px-3 py-2 text-left transition hover:border-slate-600"
                        @click="openEditSlot(wd.value, slot)"
                    >
                        <div class="flex items-center gap-2">
                            <span class="h-2.5 w-2.5 rounded-full" :style="{ backgroundColor: roleColor(slot.role_id) }" />
                            <span class="text-sm font-semibold text-white">{{ slotTimes(slot).start }}–{{ slotTimes(slot).end }}</span>
                            <span v-if="isRelativeSlot(slot)" class="rounded-full bg-emerald-500/10 px-1.5 py-0.5 text-[10px] text-emerald-300" :title="relativeSlotLabel(slot)">volgt openingsuren</span>
                            <span v-if="slot.desired_count" class="rounded-full bg-slate-800 px-2 py-0.5 text-[11px] text-slate-300">{{ slot.desired_count }}×</span>
                            <span class="ml-auto text-xs text-slate-400">{{ roleName(slot.role_id) }}</span>
                        </div>
                        <div v-if="slot.comment || slot.default_user_ids.length" class="mt-1 text-[11px] text-slate-500">
                            <span v-if="slot.default_user_ids.length" class="text-slate-300">Vast: {{ defaultUserNames(slot.default_user_ids) }}</span>
                            <span v-if="slot.comment && slot.default_user_ids.length"> · </span>
                            <span v-if="slot.comment">{{ slot.comment }}</span>
                        </div>
                    </button>
                </section>
            </div>

            <!-- Overzicht: uren per medewerker (per week, volgens vaste invullers) -->
            <section v-if="!slotsLoading" class="rounded-3xl border border-slate-800 bg-slate-900/80 p-5">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-base font-semibold text-white">Uren per medewerker <span class="text-sm font-normal text-slate-500">· per week volgens dit rooster</span></h2>
                    <span class="text-xs text-slate-400">Totaal {{ hoursLabel(templateHoursTotal) }}</span>
                </div>
                <div v-if="templateHours.length" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    <div v-for="row in templateHours" :key="row.id" class="flex items-center justify-between rounded-xl border border-slate-800 bg-slate-950/60 px-3 py-2">
                        <span class="truncate text-sm text-slate-200">{{ row.name }}</span>
                        <span class="text-sm font-semibold text-white">{{ hoursLabel(row.minutes) }}</span>
                    </div>
                </div>
                <p v-else class="text-xs text-slate-500">Nog geen vaste invullers ingesteld in dit seizoen — voeg standaard-invullers toe aan de slots.</p>
            </section>
        </div>

        <!-- ============================================================ -->
        <!--  TAB: Weekplanning                                            -->
        <!-- ============================================================ -->
        <div v-if="activeTab === 'week'" class="space-y-4">
            <div class="flex flex-wrap items-center gap-3">
                <div class="flex items-center gap-1">
                    <button type="button" class="rounded-xl border border-slate-700 px-3 py-2.5 text-sm font-medium text-slate-300 transition hover:bg-slate-800" @click="shiftWeek(-1)">‹</button>
                    <button type="button" class="rounded-xl border border-slate-700 px-3 py-2.5 text-sm font-medium text-slate-300 transition hover:bg-slate-800" @click="goToday">Deze week</button>
                    <button type="button" class="rounded-xl border border-slate-700 px-3 py-2.5 text-sm font-medium text-slate-300 transition hover:bg-slate-800" @click="shiftWeek(1)">›</button>
                </div>
                <span class="text-sm font-medium text-white">{{ weekRangeLabel }}</span>

                <div class="flex gap-1 rounded-xl border border-slate-800 bg-slate-900 p-1">
                    <button type="button" class="rounded-lg px-3 py-1.5 text-xs font-medium transition" :class="weekView === 'day' ? 'bg-slate-700 text-white' : 'text-slate-400 hover:text-slate-200'" @click="weekView = 'day'">Per dag</button>
                    <button type="button" class="rounded-lg px-3 py-1.5 text-xs font-medium transition" :class="weekView === 'person' ? 'bg-slate-700 text-white' : 'text-slate-400 hover:text-slate-200'" @click="weekView = 'person'">Per medewerker</button>
                </div>

                <button
                    type="button"
                    :disabled="!undoStack.length || undoBusy"
                    class="rounded-xl border border-slate-700 px-3 py-2 text-xs font-medium text-slate-300 transition hover:bg-slate-800 disabled:opacity-40"
                    :title="undoStack.length ? 'Ongedaan maken: ' + undoStack[undoStack.length - 1].label + ' (Ctrl+Z)' : 'Niets om ongedaan te maken'"
                    @click="doUndo"
                >↶ Ongedaan maken<span v-if="undoStack.length"> ({{ undoStack.length }})</span></button>

                <div class="ml-auto flex flex-wrap gap-2">
                    <select v-model.number="generateWeeks" :disabled="weekBusy" class="rounded-xl border border-slate-700 bg-slate-950 px-3 py-2.5 text-sm text-white outline-none focus:border-sky-500" title="Hoeveel weken vanaf deze week inplannen">
                        <option :value="1">Deze week</option>
                        <option :value="2">2 weken</option>
                        <option :value="4">4 weken</option>
                        <option :value="8">8 weken</option>
                        <option :value="12">12 weken</option>
                    </select>
                    <button type="button" :disabled="weekBusy" class="rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-blue-500 disabled:opacity-50" @click="doGenerate">Genereer uit rooster</button>
                    <button type="button" :disabled="weekBusy" class="rounded-xl border border-slate-700 px-4 py-2.5 text-sm font-medium text-slate-300 transition hover:bg-slate-800 disabled:opacity-50" @click="doReset">Reset week</button>
                </div>
            </div>

            <div v-if="weekLoading" class="py-8 text-center text-sm text-slate-400">Laden...</div>

            <div v-else-if="weekView === 'day'" class="flex items-start gap-3">
            <!-- Zijbalk: medewerkers om op een blok te slepen -->
            <aside class="sticky top-4 hidden w-52 shrink-0 rounded-2xl border border-slate-800 bg-slate-900/70 p-3 lg:block">
                <div class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-400">Medewerkers</div>
                <p class="mb-2 text-[11px] text-slate-500">Sleep een naam op een blok.</p>
                <div class="space-y-1">
                    <div
                        v-for="p in sidebarStaff"
                        :key="p.id"
                        draggable="true"
                        class="flex cursor-grab items-center justify-between rounded-lg border border-slate-800 bg-slate-950/60 px-2 py-1.5 text-xs transition hover:border-slate-600 active:cursor-grabbing"
                        @dragstart="onDragStart($event, { type: 'staff', userId: p.id })"
                        @dragend="onDragEnd"
                    >
                        <span class="truncate text-slate-200">{{ p.name }}</span>
                        <span class="ml-2 shrink-0 text-[10px]" :class="p.minutes ? 'text-slate-300' : 'text-slate-600'">{{ p.minutes ? hoursLabel(p.minutes) : '–' }}</span>
                    </div>
                </div>
            </aside>

            <div class="grid min-w-0 flex-1 gap-3 md:grid-cols-2 xl:grid-cols-4 2xl:grid-cols-7">
                <section
                    v-for="day in weekDays"
                    :key="day.date"
                    class="rounded-2xl border p-3 transition"
                    :class="[
                        day.opening && !day.opening.is_open ? 'border-slate-800/60 bg-slate-900/30' : 'border-slate-800 bg-slate-900/70',
                        dropTarget === 'day:' + day.date ? 'ring-2 ring-sky-500/70' : '',
                    ]"
                    @dragover="onDayDragOver($event, day.date)"
                    @dragleave="onDragLeave($event, 'day:' + day.date)"
                    @drop="onDayDrop($event, day.date)"
                >
                    <div class="mb-2 flex items-baseline justify-between">
                        <div>
                            <div class="text-sm font-semibold" :class="isToday(day.date) ? 'text-sky-300' : 'text-white'">{{ weekdayLabel(day.date) }}</div>
                            <div class="text-xs text-slate-500">{{ dayMonth(day.date) }}</div>
                        </div>
                        <span class="rounded-full bg-slate-800 px-2 py-0.5 text-[10px] text-slate-400">{{ seasonNameForDate(day.season_key, day.date) }}</span>
                    </div>

                    <!-- Openingsuren van die dag (incl. uitzonderingen) -->
                    <div v-if="day.opening" class="mb-2 rounded-lg px-2 py-1 text-[11px]" :class="day.opening.is_open ? 'bg-emerald-500/10 text-emerald-300' : 'bg-slate-800/70 text-slate-400'">
                        <template v-if="day.opening.is_open">Open {{ day.opening.from }}–{{ day.opening.until }}</template>
                        <template v-else>Gesloten</template>
                        <span v-if="day.opening.label" class="text-slate-400"> · {{ day.opening.label }}</span>
                    </div>

                    <!-- Gesloten dag waarop toch blokken staan -->
                    <div v-if="day.closed && shiftsForDay(day.date).length" class="mb-2 rounded-lg border border-rose-500/40 bg-rose-500/10 px-2 py-1 text-[11px] text-rose-200">
                        Gesloten, maar er staan blokken op deze dag.
                    </div>

                    <!-- Open uren zonder bezetting -->
                    <div v-if="coverageGaps(day).length" class="mb-2 rounded-lg border border-amber-500/30 bg-amber-500/10 px-2 py-1 text-[11px] text-amber-200">
                        Geen bezetting: {{ coverageGaps(day).join(', ') }}
                    </div>

                    <!-- Wie heeft verlof op deze dag -->
                    <div v-if="leavesForDay(day.date).length" class="mb-2 flex flex-wrap gap-1">
                        <span
                            v-for="l in leavesForDay(day.date)"
                            :key="l.key"
                            class="rounded px-1.5 py-0.5 text-[10px]"
                            :class="l.status === 'approved' ? 'bg-rose-500/15 text-rose-200' : 'border border-dashed border-amber-400/50 text-amber-200'"
                            :title="l.status === 'approved' ? 'Goedgekeurd verlof' : 'Verlof aangevraagd (nog niet beoordeeld)'"
                        >{{ l.name }} · {{ l.type_label }}<template v-if="l.time"> {{ l.time }}</template></span>
                    </div>

                    <div class="space-y-2">
                        <div
                            v-for="shift in shiftsForDay(day.date)"
                            :key="shift.id"
                            role="button"
                            tabindex="0"
                            draggable="true"
                            class="block w-full cursor-pointer rounded-xl border px-2.5 py-2 text-left transition hover:brightness-110"
                            :class="[
                                dropTarget === 'shift:' + shift.id ? 'ring-2 ring-sky-400' : '',
                                dragging?.type === 'shift' && dragging.shiftId === shift.id ? 'opacity-50' : '',
                            ]"
                            :style="shiftStyle(shift)"
                            @click="openEditShift(day.date, shift)"
                            @keydown.enter="openEditShift(day.date, shift)"
                            @dragstart="onDragStart($event, { type: 'shift', shiftId: shift.id })"
                            @dragend="onDragEnd"
                            @dragover="onShiftDragOver($event, shift)"
                            @dragleave="onDragLeave($event, 'shift:' + shift.id)"
                            @drop="onShiftDrop($event, shift, day.date)"
                        >
                            <div class="flex items-center gap-1.5">
                                <span class="text-xs font-semibold text-white">{{ shift.starts_at }}–{{ shift.ends_at }}</span>
                                <span class="ml-auto text-[11px] font-semibold" :class="fillTextClass(shift)">{{ fillLabel(shift) }}</span>
                            </div>
                            <div v-if="shift.role_id" class="text-[11px] text-slate-300">{{ roleName(shift.role_id) }}</div>
                            <div v-if="shift.assignments.length" class="mt-1 flex flex-wrap gap-1">
                                <span
                                    v-for="a in shift.assignments"
                                    :key="a.id"
                                    draggable="true"
                                    class="cursor-grab rounded px-1.5 py-0.5 text-[10px] active:cursor-grabbing"
                                    @dragstart.stop="onDragStart($event, { type: 'assignment', assignmentId: a.id, userId: a.user_id, fromShiftId: shift.id })"
                                    @dragend="onDragEnd"
                                    :class="userHasLeave(a.user_id, day.date, shift)
                                        ? 'bg-rose-500/25 text-rose-200 ring-1 ring-rose-400/50 line-through'
                                        : 'bg-slate-950/60 text-slate-200'"
                                    :title="userHasLeave(a.user_id, day.date, shift) ? 'Verlof aangevraagd of goedgekeurd in deze periode' : ''"
                                >{{ a.name }}</span>
                            </div>
                            <div v-if="shift.note" class="mt-1 truncate text-[10px] italic text-amber-300/80">{{ shift.note }}</div>
                        </div>

                        <button type="button" class="w-full rounded-xl border border-dashed border-slate-700 px-2 py-1.5 text-xs text-slate-500 transition hover:border-slate-500 hover:text-slate-300" @click="openNewShift(day.date)">+ blok</button>
                    </div>
                </section>
            </div>
            </div>

            <!-- ── Personenweergave: rijen = medewerkers, kolommen = dagen ── -->
            <div v-else class="overflow-x-auto rounded-2xl border border-slate-800 bg-slate-900/70">
                <table class="w-full min-w-[960px] table-fixed border-collapse text-left">
                    <thead>
                        <tr class="border-b border-slate-800">
                            <th class="w-44 px-3 py-2 text-xs font-semibold text-slate-400">Medewerker</th>
                            <th v-for="day in weekDays" :key="day.date" class="px-2 py-2 align-top">
                                <div class="text-xs font-semibold" :class="isToday(day.date) ? 'text-sky-300' : 'text-white'">{{ weekdayLabel(day.date) }} <span class="font-normal text-slate-500">{{ dayMonth(day.date) }}</span></div>
                                <div v-if="day.opening" class="text-[10px] font-normal" :class="day.opening.is_open ? 'text-emerald-300' : 'text-slate-500'">
                                    {{ day.opening.is_open ? `${day.opening.from}–${day.opening.until}` : 'Gesloten' }}
                                </div>
                                <div v-if="coverageGaps(day).length" class="text-[10px] font-normal text-amber-300" :title="'Geen bezetting: ' + coverageGaps(day).join(', ')">⚠ gat in bezetting</div>
                            </th>
                            <th class="w-16 px-2 py-2 text-right text-xs font-semibold text-slate-400">Week</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in personRows" :key="row.id" class="border-b border-slate-800/70 last:border-0">
                            <td class="px-3 py-2 align-top text-sm text-slate-200">
                                <span :class="row.is_active ? '' : 'text-slate-500'">{{ row.name }}</span>
                            </td>
                            <td
                                v-for="day in weekDays"
                                :key="day.date"
                                class="group px-1.5 py-1.5 align-top transition"
                                :class="[
                                    day.opening && !day.opening.is_open ? 'bg-slate-950/30' : '',
                                    dropTarget === `cell:${row.id}:${day.date}` ? 'bg-sky-500/15 ring-1 ring-inset ring-sky-500/60' : '',
                                ]"
                                @dragover="onCellDragOver($event, row.id, day.date)"
                                @dragleave="onDragLeave($event, `cell:${row.id}:${day.date}`)"
                                @drop="onCellDrop($event, row.id, day.date)"
                            >
                                <div
                                    v-for="l in row.leaves[day.date] || []"
                                    :key="l.key"
                                    class="mb-1 rounded px-1.5 py-0.5 text-[10px]"
                                    :class="l.status === 'approved' ? 'bg-rose-500/15 text-rose-200' : 'border border-dashed border-amber-400/50 text-amber-200'"
                                >{{ l.type_label }}<template v-if="l.time"> {{ l.time }}</template></div>

                                <div
                                    v-for="c in row.cells[day.date] || []"
                                    :key="c.assignment.id"
                                    draggable="true"
                                    class="mb-1 cursor-grab rounded-lg border px-1.5 py-1 text-[11px] active:cursor-grabbing"
                                    :class="userHasLeave(row.id, day.date, c.shift) ? 'line-through opacity-70' : ''"
                                    :style="shiftStyle(c.shift)"
                                    :title="(roleName(c.shift.role_id)) + ' · klik om het blok te openen'"
                                    @click="openEditShift(day.date, c.shift)"
                                    @dragstart="onDragStart($event, { type: 'assignment', assignmentId: c.assignment.id, userId: row.id, fromShiftId: c.shift.id })"
                                    @dragend="onDragEnd"
                                >
                                    <div class="font-semibold text-white">{{ c.shift.starts_at }}–{{ c.shift.ends_at }}</div>
                                    <div v-if="c.shift.role_id" class="truncate text-[10px] text-slate-300">{{ roleName(c.shift.role_id) }}</div>
                                </div>

                                <button
                                    type="button"
                                    class="w-full rounded-md border border-dashed border-transparent py-0.5 text-[11px] text-slate-600 transition group-hover:border-slate-700 group-hover:text-slate-400"
                                    @click="openPicker(row.id, day.date)"
                                >+</button>
                            </td>
                            <td class="px-2 py-2 text-right align-top text-sm font-semibold" :class="row.minutes ? 'text-white' : 'text-slate-600'">{{ row.minutes ? hoursLabel(row.minutes) : '–' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Overzicht: ingeplande uren per medewerker (deze week) -->
            <section v-if="!weekLoading && weekView === 'day'" class="rounded-3xl border border-slate-800 bg-slate-900/80 p-5">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-base font-semibold text-white">Uren per medewerker <span class="text-sm font-normal text-slate-500">· ingepland deze week</span></h2>
                    <span class="text-xs text-slate-400">Totaal {{ hoursLabel(weekHoursTotal) }}</span>
                </div>
                <div v-if="weekHours.length" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
                    <div v-for="row in weekHours" :key="row.id" class="flex items-center justify-between rounded-xl border border-slate-800 bg-slate-950/60 px-3 py-2">
                        <span class="truncate text-sm text-slate-200">{{ row.name }}</span>
                        <span class="text-sm font-semibold text-white">{{ hoursLabel(row.minutes) }}</span>
                    </div>
                </div>
                <p v-else class="text-xs text-slate-500">Nog niemand ingepland deze week.</p>
            </section>

            <p class="text-xs text-slate-500"><span class="text-slate-300">Slepen:</span> een medewerker uit de zijbalk op een blok zet hem in dat blok; een naam naar een ander blok verzet hem; een blok naar een andere dag verplaatst het blok. Houd <kbd class="rounded bg-slate-800 px-1">Ctrl</kbd> ingedrukt bij het loslaten om te kopiëren in plaats van te verplaatsen.<br>Klik een blok om personen toe te wijzen of het aan te passen. Een gewenst aantal toont “x van y”. <span class="text-rose-300">Een rood doorstreepte naam</span> betekent dat die persoon verlof heeft aangevraagd of gekregen tijdens die shift. Bij genereren worden gesloten dagen (uitzondering of gesloten weekdag volgens de openingsuren) overgeslagen, en vaste invullers met goedgekeurd verlof niet ingezet. Een <span class="text-amber-300">oranje melding</span> toont open uren waarop niemand ingepland staat.</p>
        </div>

        <!-- ============================================================ -->
        <!--  TAB: Verlof                                                  -->
        <!-- ============================================================ -->
        <div v-if="activeTab === 'leave'" class="space-y-4">
            <div class="flex justify-end">
                <button type="button" class="rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-blue-500" @click="openNewLeave">Verlof toevoegen</button>
            </div>

            <div v-if="leaveLoading" class="py-8 text-center text-sm text-slate-400">Laden...</div>

            <div v-else-if="leaveRequests.length === 0" class="rounded-2xl border border-slate-800 bg-slate-900 p-8 text-center text-sm text-slate-400">
                Nog geen verlof. Medewerkers vragen het aan in de staff-app, of je voegt het hier zelf toe.
            </div>

            <div v-else class="space-y-3">
                <article
                    v-for="req in leaveRequests"
                    :key="req.id"
                    class="rounded-2xl border bg-slate-900/70 p-4"
                    :class="req.status === 'pending' && req.conflict_count > 0 ? 'border-rose-500/40' : 'border-slate-800'"
                >
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <span class="font-semibold text-white">{{ req.staff_name }}</span>
                                <span
                                    class="rounded-full px-2 py-0.5 text-[11px] font-medium"
                                    :class="{
                                        'bg-amber-500/15 text-amber-300': req.status === 'pending',
                                        'bg-emerald-500/15 text-emerald-300': req.status === 'approved',
                                        'bg-rose-500/15 text-rose-300': req.status === 'rejected',
                                        'bg-slate-700/40 text-slate-400': req.status === 'cancelled',
                                    }"
                                >{{ req.status_label }}</span>
                                <span class="flex items-center gap-1 rounded-full bg-slate-800 px-2 py-0.5 text-[11px] text-slate-300">
                                    <span class="h-2 w-2 rounded-full" :style="{ backgroundColor: req.type_color }" />{{ req.type_label }}
                                </span>
                                <span v-if="req.source === 'backoffice'" class="text-[11px] text-slate-500">zelf ingevoerd</span>
                            </div>
                            <div class="mt-1 text-sm text-slate-300">{{ req.period_label }} <span class="text-slate-500">· {{ req.days }} dag(en)<template v-if="req.time_label"> · {{ req.time_label }}</template></span></div>
                            <div v-if="req.reason" class="mt-1 text-sm text-slate-400">“{{ req.reason }}”</div>
                            <div v-if="req.reviewed_at_label" class="mt-1 text-[11px] text-slate-500">Beoordeeld op {{ req.reviewed_at_label }}</div>
                        </div>

                        <div v-if="req.status === 'pending'" class="flex shrink-0 flex-wrap gap-2">
                            <button
                                v-if="req.conflict_count > 0"
                                type="button"
                                :disabled="leaveBusyId === req.id"
                                class="rounded-xl bg-emerald-600 px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-emerald-500 disabled:opacity-50"
                                title="Goedkeuren en de persoon uit de botsende shiften halen"
                                @click="reviewLeave(req, 'approve', true)"
                            >Goedkeuren + uit shiften halen</button>
                            <button
                                type="button"
                                :disabled="leaveBusyId === req.id"
                                class="rounded-xl px-3.5 py-2 text-sm font-semibold transition disabled:opacity-50"
                                :class="req.conflict_count > 0 ? 'border border-emerald-600/60 text-emerald-300 hover:bg-emerald-600/10' : 'bg-emerald-600 text-white hover:bg-emerald-500'"
                                @click="reviewLeave(req, 'approve')"
                            >{{ req.conflict_count > 0 ? 'Enkel goedkeuren' : 'Goedkeuren' }}</button>
                            <button
                                type="button"
                                :disabled="leaveBusyId === req.id"
                                class="rounded-xl border border-slate-700 px-3.5 py-2 text-sm font-medium text-slate-300 transition hover:bg-slate-800 disabled:opacity-50"
                                @click="reviewLeave(req, 'reject')"
                            >Afwijzen</button>
                            <button type="button" class="rounded-xl border border-slate-700 px-3 py-2 text-sm text-slate-300 transition hover:bg-slate-800" @click="openEditLeave(req)">Bewerken</button>
                        </div>
                        <div v-else-if="req.status === 'approved'" class="flex shrink-0 flex-wrap gap-2">
                            <button
                                v-if="req.conflict_count > 0"
                                type="button"
                                :disabled="leaveBusyId === req.id"
                                class="rounded-xl border border-rose-500/40 px-3 py-2 text-sm font-medium text-rose-200 transition hover:bg-rose-500/10 disabled:opacity-50"
                                @click="clearLeaveConflicts(req)"
                            >Uit shiften halen</button>
                            <button type="button" class="rounded-xl border border-slate-700 px-3 py-2 text-sm text-slate-300 transition hover:bg-slate-800" @click="openEditLeave(req)">Bewerken</button>
                            <button type="button" :disabled="leaveBusyId === req.id" class="rounded-xl border border-slate-700 px-3 py-2 text-sm text-slate-400 transition hover:bg-slate-800 disabled:opacity-50" @click="doCancelLeave(req)">Intrekken</button>
                        </div>
                    </div>

                    <!-- Visuele conflictmelding: valt samen met ingeplande shiften -->
                    <div v-if="req.conflict_count > 0" class="mt-3 rounded-xl border border-rose-500/30 bg-rose-500/10 px-3.5 py-3">
                        <div class="flex items-center gap-2 text-sm font-semibold text-rose-200">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" /></svg>
                            Valt samen met {{ req.conflict_count }} ingeplande shift(en)
                        </div>
                        <ul class="mt-2 space-y-1">
                            <li v-for="c in req.conflicts" :key="c.id" class="text-[13px] text-rose-100/90">
                                {{ c.date_label }} · {{ c.time_label }}<span v-if="c.role_name"> · {{ c.role_name }}</span>
                            </li>
                        </ul>
                    </div>
                </article>
            </div>
        </div>

        <!-- Modals -->
        <RoleFormModal :open="roleModalOpen" :saving="roleSaving" :error="roleError" :role="activeRole" @close="roleModalOpen = false" @submit="handleRoleSubmit" @delete="handleRoleDelete" />

        <SlotFormModal
            :open="slotModalOpen" :saving="slotSaving" :error="slotError" :slot="activeSlot"
            :roles="roles" :staff="staff"
            :weekday-label="activeWeekdayLabel" :season-label="seasonLabel(selectedSeason)"
            :opening="activeWeekday ? (slotOpening[activeWeekday] || null) : null"
            @close="slotModalOpen = false" @submit="handleSlotSubmit" @delete="handleSlotDelete"
        />

        <!-- Blok kiezen (personenweergave) -->
        <teleport to="body">
            <div v-if="picker" class="fixed inset-0 z-50 flex items-center justify-center p-4">
                <div class="absolute inset-0 bg-slate-950/80" @click="picker = null" />
                <div class="relative z-10 w-full max-w-sm rounded-3xl border border-slate-800 bg-slate-900 p-5 shadow-2xl">
                    <h2 class="text-base font-semibold text-white">{{ picker.title }}</h2>
                    <p class="mt-1 text-xs text-slate-400">{{ fullDate(picker.date) }}</p>
                    <div class="mt-4 space-y-2">
                        <button
                            v-for="sh in pickerShifts"
                            :key="sh.id"
                            type="button"
                            class="block w-full rounded-xl border px-3 py-2 text-left transition hover:brightness-125 disabled:opacity-40"
                            :style="shiftStyle(sh)"
                            :disabled="sh.assignments.some(a => a.user_id === picker.personId)"
                            @click="pickShift(sh)"
                        >
                            <div class="flex items-center gap-2">
                                <span class="text-sm font-semibold text-white">{{ sh.starts_at }}–{{ sh.ends_at }}</span>
                                <span class="ml-auto text-xs font-semibold" :class="fillTextClass(sh)">{{ fillLabel(sh) }}</span>
                            </div>
                            <div class="text-xs text-slate-300">{{ roleName(sh.role_id) }}<span v-if="sh.assignments.some(a => a.user_id === picker.personId)"> · staat er al in</span></div>
                        </button>
                        <p v-if="!pickerShifts.length" class="text-sm text-slate-400">Er zijn nog geen blokken op deze dag.</p>
                    </div>
                    <div class="mt-4 flex gap-2">
                        <button type="button" class="rounded-xl border border-slate-700 px-3 py-2 text-sm text-slate-300 transition hover:bg-slate-800" @click="pickerNewShift">+ Nieuw blok</button>
                        <button type="button" class="ml-auto rounded-xl border border-slate-700 px-3 py-2 text-sm text-slate-300 transition hover:bg-slate-800" @click="picker = null">Annuleren</button>
                    </div>
                </div>
            </div>
        </teleport>

        <LeaveFormModal
            :open="leaveModalOpen" :saving="leaveSaving" :error="leaveError"
            :leave="activeLeave" :staff="staff" :types="leaveTypes"
            @close="leaveModalOpen = false" @submit="handleLeaveSubmit"
        />

        <ShiftEditModal
            :open="shiftModalOpen" :saving="shiftSaving" :assignment-busy="assignmentBusy" :error="shiftError"
            :shift="activeShift" :roles="roles" :staff="staff" :date-label="activeShiftDate ? fullDate(activeShiftDate) : ''"
            @close="shiftModalOpen = false" @submit="handleShiftSubmit" @delete="handleShiftDelete"
            @add-assignment="handleAddAssignment" @remove-assignment="handleRemoveAssignment"
        />
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import RoleFormModal from '../components/RoleFormModal.vue'
import SlotFormModal from '../components/SlotFormModal.vue'
import ShiftEditModal from '../components/ShiftEditModal.vue'
import LeaveFormModal from '../components/LeaveFormModal.vue'
import {
    addAssignment, createRole, createShift, createSlot,
    deleteRole, deleteShift, deleteSlot, fetchRosterBase, fetchSlots, fetchWeek,
    generateWeek, removeAssignment, resetWeek, updateRole, updateShift, updateSlot,
    fetchLeaveRequests, approveLeave, rejectLeave, createLeave, updateLeave, cancelLeave,
    moveShift, moveAssignment, reassignAssignment,
} from '../services/rosterApi'

// ─── Constanten ─────────────────────────────────────────────────────────────
const weekdays = [
    { value: 1, label: 'Maandag',   short: 'Ma' },
    { value: 2, label: 'Dinsdag',   short: 'Di' },
    { value: 3, label: 'Woensdag',  short: 'Wo' },
    { value: 4, label: 'Donderdag', short: 'Do' },
    { value: 5, label: 'Vrijdag',   short: 'Vr' },
    { value: 6, label: 'Zaterdag',  short: 'Za' },
    { value: 7, label: 'Zondag',    short: 'Zo' },
]
const tabs = [
    { key: 'roles',    label: 'Rollen' },
    { key: 'template', label: 'Algemeen rooster' },
    { key: 'week',     label: 'Weekplanning' },
    { key: 'leave',    label: 'Verlof' },
]
const SEASON_LABELS = { regular: 'Normale weken', school_vac: 'Schoolvakanties', summer: 'Zomervakantie' }

// ─── State ──────────────────────────────────────────────────────────────────
const activeTab = ref('roles')
const loading   = ref(false)
const error     = ref('')
const success   = ref('')

const roles   = ref([])
const staff   = ref([])
const seasons = ref([])

// Rollen
const roleModalOpen = ref(false)
const roleSaving    = ref(false)
const roleError     = ref('')
const activeRole    = ref(null)

// Slots
const selectedSeason = ref('regular')
const slots          = ref([])
const slotOpening    = ref({})   // weekday → { is_open, from, until } voor het gekozen seizoen
const slotsLoading   = ref(false)
const slotModalOpen  = ref(false)
const slotSaving     = ref(false)
const slotError      = ref('')
const activeSlot     = ref(null)
const activeWeekday  = ref(null)

// Week
const weekStart   = ref(mondayOf(new Date()))
const weekDays    = ref([])
const weekShifts  = ref([])
const weekLeaves  = ref([])
const weekLoading = ref(false)
const weekBusy    = ref(false)
const generateWeeks = ref(1)
const shiftModalOpen = ref(false)
const shiftSaving    = ref(false)
const shiftError     = ref('')
const assignmentBusy = ref(false)
const activeShift    = ref(null)
const activeShiftDate= ref(null)

// Verlof
const leaveRequests   = ref([])
const leaveLoading    = ref(false)
const leaveBusyId     = ref(null)
const leavePendingCount = ref(0)
const leaveTypes      = ref([])
const leaveModalOpen  = ref(false)
const leaveSaving     = ref(false)
const leaveError      = ref('')
const activeLeave     = ref(null)

// ─── Datum-helpers ──────────────────────────────────────────────────────────
function toISO(d) {
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}
function mondayOf(date) {
    const d = new Date(date)
    d.setDate(d.getDate() - ((d.getDay() + 6) % 7))
    return toISO(d)
}
function addDaysISO(iso, n) {
    const d = new Date(iso + 'T00:00:00'); d.setDate(d.getDate() + n); return toISO(d)
}
function dayMonth(iso) {
    return new Date(iso + 'T00:00:00').toLocaleDateString('nl-BE', { day: '2-digit', month: '2-digit' })
}
function fullDate(iso) {
    return new Date(iso + 'T00:00:00').toLocaleDateString('nl-BE', { weekday: 'long', day: 'numeric', month: 'long' })
}
function weekdayLabel(iso) {
    const wd = (new Date(iso + 'T00:00:00').getDay() + 6) % 7
    return weekdays[wd].label
}
function isToday(iso) { return iso === toISO(new Date()) }

const weekRangeLabel = computed(() => {
    if (weekDays.value.length < 7) return ''
    const a = new Date(weekDays.value[0].date + 'T00:00:00')
    const b = new Date(weekDays.value[6].date + 'T00:00:00')
    const fmt = (d) => d.toLocaleDateString('nl-BE', { day: 'numeric', month: 'short' })
    return `${fmt(a)} – ${fmt(b)} ${b.getFullYear()}`
})

// ─── Seizoen-helpers ────────────────────────────────────────────────────────
const seasonOptions = computed(() => {
    const keys = ['regular', ...seasons.value.map(s => s.season_key)]
    return [...new Set(keys)]
})
// Eén season_key kan meerdere periodes groeperen (bv. school_vac = herfst-, kerst-,
// krokus- en paasvakantie). Het label noemt dan de groep + de vakanties erin.
function seasonNames(key) {
    return [...new Set(seasons.value.filter(s => s.season_key === key).map(s => s.season_name).filter(Boolean))]
}
function seasonLabel(key) {
    const names = seasonNames(key)
    if (names.length === 1 && !SEASON_LABELS[key]) return names[0]
    if (names.length > 1) {
        const short = names.map(n => n.replace(/vakantie$/i, ''))
        return `${SEASON_LABELS[key] ?? key} (${short.join(', ')})`
    }
    return SEASON_LABELS[key] ?? names[0] ?? key
}
// Naam van de concrete periode waarin een datum valt (voor het weekbord).
function seasonNameForDate(key, date) {
    const hit = seasons.value.find(s => s.season_key === key && s.date_from <= date && date <= s.date_until)
    return hit?.season_name ?? SEASON_LABELS[key] ?? key
}
function seasonRange(key) {
    const today = toISO(new Date())
    const periods = seasons.value
        .filter(s => s.season_key === key && s.date_until >= today)
        .sort((a, b) => a.date_from.localeCompare(b.date_from))
    if (!periods.length) return ''
    const fmt = (iso) => new Date(iso + 'T00:00:00').toLocaleDateString('nl-BE', { day: 'numeric', month: 'short' })
    return 'Komende periodes: ' + periods.slice(0, 4)
        .map(p => `${p.season_name} ${fmt(p.date_from)} – ${fmt(p.date_until)}`)
        .join(' · ')
}

// ─── Rol-helpers ────────────────────────────────────────────────────────────
const rolesById = computed(() => Object.fromEntries(roles.value.map(r => [r.id, r])))
function roleColor(id) { return rolesById.value[id]?.color || '#64748b' }
function roleName(id) { return rolesById.value[id]?.name || 'Geen rol' }

// ─── Medewerker-helpers ─────────────────────────────────────────────────────
const staffById = computed(() => Object.fromEntries(staff.value.map(s => [s.id, s])))
function staffName(id) { return staffById.value[id]?.name || ('#' + id) }
function defaultUserNames(ids) { return (ids || []).map(staffName).join(', ') }

// ─── Rollen ─────────────────────────────────────────────────────────────────
function openNewRole() { activeRole.value = null; roleError.value = ''; roleModalOpen.value = true }
function openEditRole(role) { activeRole.value = role; roleError.value = ''; roleModalOpen.value = true }

async function handleRoleSubmit(payload) {
    roleSaving.value = true; roleError.value = ''
    try {
        if (activeRole.value?.id) {
            const updated = await updateRole(activeRole.value.id, payload)
            roles.value = roles.value.map(r => (r.id === updated.id ? updated : r))
        } else {
            roles.value.push(await createRole(payload))
        }
        roleModalOpen.value = false
    } catch (err) {
        roleError.value = err?.data?.message || 'Opslaan mislukt.'
    } finally {
        roleSaving.value = false
    }
}
async function handleRoleDelete() {
    if (!activeRole.value?.id) return
    roleSaving.value = true; roleError.value = ''
    try {
        await deleteRole(activeRole.value.id)
        roles.value = roles.value.filter(r => r.id !== activeRole.value.id)
        roleModalOpen.value = false
    } catch (err) {
        roleError.value = err?.data?.message || 'Verwijderen mislukt.'
    } finally {
        roleSaving.value = false
    }
}

// ─── Slots ──────────────────────────────────────────────────────────────────
const activeWeekdayLabel = computed(() => weekdays.find(w => w.value === activeWeekday.value)?.label || '')
function slotsForDay(weekday) { return slots.value.filter(s => s.weekday === weekday) }

// ─── Relatieve slot-tijden (volgen de openingsuren) ─────────────────────────
function isRelativeSlot(slot) {
    return (slot.start_anchor && slot.start_anchor !== 'fixed') || (slot.end_anchor && slot.end_anchor !== 'fixed')
}
function minutesToHM(min) {
    const v = ((min % 1440) + 1440) % 1440
    return `${String(Math.floor(v / 60)).padStart(2, '0')}:${String(v % 60).padStart(2, '0')}`
}
// Tijden zoals ze in dit seizoen op deze weekdag uitkomen.
function slotTimes(slot) {
    const o = slotOpening.value[slot.weekday]
    const open = o && o.is_open && o.from && o.until
    const one = (anchor, offset, fixed) => {
        if (!anchor || anchor === 'fixed' || !open) return fixed
        return minutesToHM(parseHM(anchor === 'open' ? o.from : o.until) + (offset || 0))
    }
    return {
        start: one(slot.start_anchor, slot.start_offset, slot.starts_at),
        end:   one(slot.end_anchor, slot.end_offset, slot.ends_at),
    }
}
function anchorText(anchor, offset, fixed) {
    if (!anchor || anchor === 'fixed') return fixed
    const name = anchor === 'open' ? 'opening' : 'sluiting'
    if (!offset) return name
    return `${name} ${offset < 0 ? '−' : '+'}${Math.abs(offset)} min`
}
function relativeSlotLabel(slot) {
    return `${anchorText(slot.start_anchor, slot.start_offset, slot.starts_at)} tot ${anchorText(slot.end_anchor, slot.end_offset, slot.ends_at)}`
}

async function loadSlots() {
    slotsLoading.value = true; error.value = ''
    try {
        const res = await fetchSlots(selectedSeason.value)
        slots.value = res.slots || []
        slotOpening.value = res.opening || {}
    } catch (err) {
        error.value = err?.data?.message || 'Kon slots niet laden.'
    } finally {
        slotsLoading.value = false
    }
}

function openNewSlot(weekday) { activeWeekday.value = weekday; activeSlot.value = null; slotError.value = ''; slotModalOpen.value = true }
function openEditSlot(weekday, slot) { activeWeekday.value = weekday; activeSlot.value = slot; slotError.value = ''; slotModalOpen.value = true }

async function handleSlotSubmit(payload) {
    slotSaving.value = true; slotError.value = ''
    const body = { ...payload, season_key: selectedSeason.value, weekday: activeWeekday.value }
    try {
        if (activeSlot.value?.id) {
            const res = await updateSlot(activeSlot.value.id, body)
            slots.value = slots.value.map(s => (s.id === res.slot.id ? res.slot : s))
        } else {
            const res = await createSlot(body)
            slots.value.push(res.slot)
        }
        slotModalOpen.value = false
    } catch (err) {
        slotError.value = err?.data?.message || 'Opslaan mislukt.'
    } finally {
        slotSaving.value = false
    }
}
async function handleSlotDelete() {
    if (!activeSlot.value?.id) return
    slotSaving.value = true; slotError.value = ''
    try {
        await deleteSlot(activeSlot.value.id)
        slots.value = slots.value.filter(s => s.id !== activeSlot.value.id)
        slotModalOpen.value = false
    } catch (err) {
        slotError.value = err?.data?.message || 'Verwijderen mislukt.'
    } finally {
        slotSaving.value = false
    }
}

// ─── Week ───────────────────────────────────────────────────────────────────
function shiftsForDay(date) { return weekShifts.value.filter(s => s.date === date) }

function shiftStyle(shift) {
    const c = roleColor(shift.role_id)
    return { borderColor: c + '66', backgroundColor: c + '1a' }
}
function fillLabel(shift) {
    return shift.desired_count ? `${shift.filled_count}/${shift.desired_count}` : `${shift.filled_count}`
}
function fillTextClass(shift) {
    if (!shift.desired_count) return 'text-slate-400'
    if (shift.filled_count < shift.desired_count) return 'text-amber-300'
    if (shift.filled_count > shift.desired_count) return 'text-violet-300'
    return 'text-emerald-300'
}

function applyWeek(res) {
    weekStart.value = res.week_start
    weekDays.value  = res.days || []
    weekShifts.value = res.shifts || []
    weekLeaves.value = res.leaves || []
    if (res.roles) roles.value = res.roles
    if (res.staff) staff.value = res.staff
}

// Valt dit verlof op deze dag (en, bij deeldag-verlof, binnen de uren van de shift)?
function leaveCovers(l, date, shift = null) {
    if (date < l.start_date || date > l.end_date) return false
    if (!l.start_time || !l.end_time || !shift) return true
    let s = parseHM(shift.starts_at), e = parseHM(shift.ends_at)
    if (e <= s) e += 1440
    let ls = parseHM(l.start_time), le = parseHM(l.end_time)
    if (le <= ls) le += 1440
    return s < le && ls < e
}

// Heeft deze persoon (aangevraagd/goedgekeurd) verlof tijdens deze shift?
function userHasLeave(userId, date, shift = null) {
    return weekLeaves.value.some(l => l.user_id === userId && leaveCovers(l, date, shift))
}

// Open uren van de dag waarop niemand (zonder verlof) ingepland staat.
// Geeft labels terug zoals "14:00–15:30"; gaten korter dan 15 min worden genegeerd.
function coverageGaps(day) {
    const o = day.opening
    if (!o || !o.is_open || !o.from || !o.until) return []
    const openFrom = parseHM(o.from)
    let openUntil = parseHM(o.until)
    if (openUntil <= openFrom) openUntil += 1440

    const covered = shiftsForDay(day.date)
        .filter(sh => sh.status !== 'cancelled')
        .filter(sh => (sh.assignments || []).some(a => !userHasLeave(a.user_id, day.date, sh)))
        .map(sh => {
            const s = parseHM(sh.starts_at)
            let e = parseHM(sh.ends_at)
            if (e <= s) e += 1440
            return [s, e]
        })
        .sort((a, b) => a[0] - b[0])

    const gaps = []
    let cursor = openFrom
    for (const [s, e] of covered) {
        if (s >= openUntil) break
        if (s > cursor) gaps.push([cursor, s])
        cursor = Math.max(cursor, e)
        if (cursor >= openUntil) break
    }
    if (cursor < openUntil) gaps.push([cursor, openUntil])

    return gaps
        .filter(([a, b]) => b - a >= 15)
        .map(([a, b]) => `${minutesToHM(a)}–${minutesToHM(b)}`)
}

// Verlof dat op deze dag valt, voor de lijn bovenaan de dagkolom.
function leavesForDay(date) {
    return weekLeaves.value
        .filter(l => leaveCovers(l, date))
        .map((l, i) => ({
            key: `${l.user_id}-${l.start_date}-${i}`,
            name: staffName(l.user_id),
            type_label: l.type_label || 'Verlof',
            time: l.start_time && l.end_time ? `${l.start_time}–${l.end_time}` : '',
            status: l.status,
        }))
}

// ─── Uren-overzicht per medewerker ──────────────────────────────────────────
function parseHM(t) {
    if (!t) return 0
    const [h, m] = String(t).split(':')
    return (parseInt(h, 10) || 0) * 60 + (parseInt(m, 10) || 0)
}
function durationMinutes(start, end) {
    let s = parseHM(start), e = parseHM(end)
    if (e < s) e += 1440 // overnacht
    return Math.max(0, e - s)
}
function hoursLabel(min) {
    const h = Math.floor(min / 60), m = min % 60
    if (h && m) return `${h}u${String(m).padStart(2, '0')}`
    if (h) return `${h}u`
    return `${m}m`
}

// Algemeen rooster: uren per week per medewerker volgens de vaste invullers.
const templateHours = computed(() => {
    const map = new Map()
    for (const slot of slots.value) {
        const t = slotTimes(slot)
        const mins = durationMinutes(t.start, t.end)
        for (const uid of (slot.default_user_ids || [])) {
            map.set(uid, (map.get(uid) || 0) + mins)
        }
    }
    return [...map.entries()]
        .map(([id, minutes]) => ({ id, name: staffName(id), minutes }))
        .sort((a, b) => b.minutes - a.minutes)
})
const templateHoursTotal = computed(() => templateHours.value.reduce((s, x) => s + x.minutes, 0))

// Weekplanning: ingeplande uren per medewerker voor de getoonde week.
const weekHours = computed(() => {
    const map = new Map()
    for (const shift of weekShifts.value) {
        const mins = durationMinutes(shift.starts_at, shift.ends_at)
        for (const a of (shift.assignments || [])) {
            const cur = map.get(a.user_id)
            map.set(a.user_id, { name: a.name, minutes: (cur?.minutes || 0) + mins })
        }
    }
    return [...map.entries()]
        .map(([id, v]) => ({ id, name: v.name, minutes: v.minutes }))
        .sort((a, b) => b.minutes - a.minutes)
})
const weekHoursTotal = computed(() => weekHours.value.reduce((s, x) => s + x.minutes, 0))

async function loadWeek() {
    weekLoading.value = true; error.value = ''
    try {
        applyWeek(await fetchWeek(weekStart.value))
    } catch (err) {
        error.value = err?.data?.message || 'Kon weekplanning niet laden.'
    } finally {
        weekLoading.value = false
    }
}
function shiftWeek(delta) { weekStart.value = addDaysISO(weekStart.value, delta * 7); undoStack.value = []; loadWeek() }
function goToday() { weekStart.value = mondayOf(new Date()); undoStack.value = []; loadWeek() }

async function doGenerate() {
    weekBusy.value = true; error.value = ''; success.value = ''
    try {
        undoStack.value = []
        const res = await generateWeek(weekStart.value, generateWeeks.value)
        applyWeek(res)
        const scope = res.weeks > 1 ? ` over ${res.weeks} weken` : ''
        const parts = [res.created > 0
            ? `${res.created} blok(ken) gegenereerd${scope}.`
            : `Geen nieuwe blokken${scope} — alle dagen hadden al planning.`]
        if (res.closed_days?.length) {
            const list = res.closed_days.map(d => dayMonth(d.date) + (d.label ? ` (${d.label})` : '')).join(', ')
            parts.push(`Overgeslagen want gesloten: ${list}.`)
        }
        if (res.skipped_defaults > 0) {
            parts.push(`${res.skipped_defaults} vaste invuller(s) niet ingezet wegens verlof.`)
        }
        success.value = parts.join(' ')
        setTimeout(() => (success.value = ''), 6000)
    } catch (err) {
        error.value = err?.data?.message || 'Genereren mislukt.'
    } finally {
        weekBusy.value = false
    }
}
async function doReset() {
    if (!confirm('De volledige week terugzetten naar het algemene rooster? Aanpassingen van deze week gaan verloren.')) return
    weekBusy.value = true; error.value = ''
    try {
        undoStack.value = []
        applyWeek(await resetWeek(weekStart.value))
        success.value = 'Week teruggezet.'
        setTimeout(() => (success.value = ''), 3000)
    } catch (err) {
        error.value = err?.data?.message || 'Reset mislukt.'
    } finally {
        weekBusy.value = false
    }
}

// ─── Slepen (drag & drop) op het weekbord ───────────────────────────────────
const dragging   = ref(null)   // { type: 'staff'|'assignment'|'shift', ... }
const dropTarget = ref(null)   // 'shift:<id>' | 'day:<date>'

// Zijbalk: actieve medewerkers met hun ingeplande uren deze week.
const sidebarStaff = computed(() => {
    const mins = Object.fromEntries(weekHours.value.map(r => [r.id, r.minutes]))
    return staff.value
        .filter(p => p.is_active)
        .map(p => ({ id: p.id, name: p.name, minutes: mins[p.id] || 0 }))
})

function onDragStart(e, payload) {
    dragging.value = payload
    e.dataTransfer.effectAllowed = 'copyMove'
    e.dataTransfer.setData('text/plain', payload.type) // nodig voor Firefox
}
function onDragEnd() { dragging.value = null; dropTarget.value = null }
function onDragLeave(e, key) {
    if (dropTarget.value === key && !e.currentTarget.contains(e.relatedTarget)) dropTarget.value = null
}
function dropEffect(e) { return (e.ctrlKey || e.altKey) ? 'copy' : 'move' }

function onShiftDragOver(e, shift) {
    const d = dragging.value
    if (!d || d.type === 'shift') return          // blokken laat je op de dag vallen
    if (d.type === 'assignment' && d.fromShiftId === shift.id) return
    e.preventDefault(); e.stopPropagation()
    e.dataTransfer.dropEffect = d.type === 'staff' ? 'copy' : dropEffect(e)
    dropTarget.value = 'shift:' + shift.id
}
function onDayDragOver(e, date) {
    const d = dragging.value
    if (!d || d.type !== 'shift') return
    e.preventDefault()
    e.dataTransfer.dropEffect = dropEffect(e)
    dropTarget.value = 'day:' + date
}

// Week stil herladen (zonder "Laden..."), zodat het bord niet verspringt.
async function refreshWeek() {
    try { applyWeek(await fetchWeek(weekStart.value)) } catch { /* fout volgt bij volgende actie */ }
}

async function onShiftDrop(e, shift, date) {
    const d = dragging.value
    if (!d || d.type === 'shift') return
    e.preventDefault(); e.stopPropagation()
    const copy = e.ctrlKey || e.altKey
    onDragEnd()
    error.value = ''

    if (userHasLeave(d.userId, date, shift)) {
        if (!confirm(`${staffName(d.userId)} heeft verlof tijdens dit blok. Toch inplannen?`)) return
    }
    try {
        if (d.type === 'staff') {
            if (shift.assignments.some(a => a.user_id === d.userId)) return
            await assignWithUndo(shift.id, d.userId)
        } else if (d.type === 'assignment') {
            await moveAssignmentWithUndo(d, shift.id, copy)
        }
        await refreshWeek()
    } catch (err) {
        error.value = err?.data?.message || 'Slepen mislukt.'
    }
}

// ─── Ongedaan maken ─────────────────────────────────────────────────────────
// Elke sleep-/kies-actie legt de omgekeerde actie op een stapel.
const undoStack = ref([])   // [{ label, run: async () => {} }]
const undoBusy  = ref(false)
function pushUndo(label, run) {
    undoStack.value.push({ label, run })
    if (undoStack.value.length > 30) undoStack.value.shift()
}
async function doUndo() {
    const item = undoStack.value.pop()
    if (!item || undoBusy.value) return
    undoBusy.value = true; error.value = ''
    try {
        await item.run()
        flash(`Ongedaan gemaakt: ${item.label}.`, 2500)
    } catch (err) {
        error.value = err?.data?.message || 'Ongedaan maken mislukt (de planning is intussen gewijzigd).'
    } finally {
        await refreshWeek()
        undoBusy.value = false
    }
}
function onKeydown(e) {
    if (activeTab.value !== 'week' || !(e.ctrlKey || e.metaKey) || e.key.toLowerCase() !== 'z') return
    const tag = (e.target?.tagName || '').toLowerCase()
    if (tag === 'input' || tag === 'textarea' || tag === 'select' || e.target?.isContentEditable) return
    if (shiftModalOpen.value || leaveModalOpen.value || picker.value) return
    e.preventDefault()
    doUndo()
}

async function assignWithUndo(shiftId, userId) {
    const res = await addAssignment(shiftId, userId)
    const id = res?.assignment?.id
    if (id) pushUndo(`${staffName(userId)} ingepland`, () => removeAssignment(id))
}

// d = { assignmentId, userId, fromShiftId }
async function moveAssignmentWithUndo(d, targetShiftId, copy) {
    const res = await moveAssignment(d.assignmentId, targetShiftId, copy)
    const name = staffName(d.userId)
    if (copy) {
        if (res.created) pushUndo(`${name} gekopieerd`, () => removeAssignment(res.assignment_id))
    } else if (res.created) {
        pushUndo(`${name} verzet`, () => moveAssignment(res.assignment_id, d.fromShiftId, false))
    } else {
        // Stond al in het doelblok: enkel de oude plek terugzetten.
        pushUndo(`${name} verzet`, () => addAssignment(d.fromShiftId, d.userId))
    }
}

// ─── Personenweergave ───────────────────────────────────────────────────────
const weekView = ref('day')   // 'day' | 'person'

const personRows = computed(() => {
    const assignedIds = new Set(weekShifts.value.flatMap(s => s.assignments.map(a => a.user_id)))
    const people = staff.value.filter(p => p.is_active || assignedIds.has(p.id))
    return people.map(p => {
        const cells = {}
        const leaves = {}
        let minutes = 0
        for (const day of weekDays.value) {
            cells[day.date] = []
            leaves[day.date] = weekLeaves.value
                .filter(l => l.user_id === p.id && leaveCovers(l, day.date))
                .map((l, i) => ({
                    key: `${l.start_date}-${i}`,
                    type_label: l.type_label || 'Verlof',
                    time: l.start_time && l.end_time ? `${l.start_time}–${l.end_time}` : '',
                    status: l.status,
                }))
        }
        for (const shift of weekShifts.value) {
            const a = shift.assignments.find(x => x.user_id === p.id)
            if (!a || !cells[shift.date]) continue
            cells[shift.date].push({ shift, assignment: a })
            minutes += durationMinutes(shift.starts_at, shift.ends_at)
        }
        return { id: p.id, name: p.name, is_active: p.is_active, cells, leaves, minutes }
    })
})

function onCellDragOver(e, personId, date) {
    const d = dragging.value
    if (!d || d.type !== 'assignment') return
    e.preventDefault()
    e.dataTransfer.dropEffect = dropEffect(e)
    dropTarget.value = `cell:${personId}:${date}`
}

// Plan persoon `personId` in blok `shiftId` vanuit een gesleepte toewijzing.
async function applyCellDrop(d, personId, targetShiftId, copy) {
    const name = staffName(personId)
    if (targetShiftId === d.fromShiftId) {
        if (personId === d.userId) return
        if (copy) {
            await assignWithUndo(targetShiftId, personId)
        } else {
            await reassignAssignment(d.assignmentId, personId)
            pushUndo(`${staffName(d.userId)} vervangen door ${name}`, () => reassignAssignment(d.assignmentId, d.userId))
        }
        return
    }
    if (personId === d.userId) {
        await moveAssignmentWithUndo(d, targetShiftId, copy)
        return
    }
    const res = await addAssignment(targetShiftId, personId)
    const newId = res?.assignment?.id
    if (!copy) await removeAssignment(d.assignmentId)
    pushUndo(`${name} ingepland`, async () => {
        if (newId) await removeAssignment(newId)
        if (!copy) await addAssignment(d.fromShiftId, d.userId)
    })
}

async function onCellDrop(e, personId, date) {
    const d = dragging.value
    if (!d || d.type !== 'assignment') return
    e.preventDefault()
    const copy = e.ctrlKey || e.altKey
    onDragEnd()
    error.value = ''

    const from = weekShifts.value.find(s => s.id === d.fromShiftId)
    if (!from) return

    // Zelfde dag → zelfde blok. Andere dag → blok met dezelfde uren en rol, anders kiezen.
    let target = null
    if (from.date === date) {
        target = from
    } else {
        const same = shiftsForDay(date).filter(s =>
            s.starts_at === from.starts_at && s.ends_at === from.ends_at && s.role_id === from.role_id)
        if (same.length === 1) target = same[0]
    }

    if (!target) {
        openPicker(personId, date, async (shift) => applyCellDrop(d, personId, shift.id, copy),
            `${staffName(personId)}: kies een blok`)
        return
    }
    if (userHasLeave(personId, date, target) && !confirm(`${staffName(personId)} heeft verlof tijdens dit blok. Toch inplannen?`)) return
    if (target.id !== from.id && target.assignments.some(a => a.user_id === personId) && personId !== d.userId) return

    try {
        await applyCellDrop(d, personId, target.id, copy)
        await refreshWeek()
    } catch (err) {
        error.value = err?.data?.message || 'Slepen mislukt.'
    }
}

// Blok-kiezer: klik op "+" in een cel, of na slepen naar een dag zonder passend blok.
const picker = ref(null)   // { personId, date, title, onPick }
const pickerShifts = computed(() => picker.value ? shiftsForDay(picker.value.date) : [])
function openPicker(personId, date, onPick = null, title = null) {
    picker.value = {
        personId, date,
        title: title || `${staffName(personId)} inplannen`,
        onPick: onPick || ((shift) => assignWithUndo(shift.id, personId)),
    }
}
async function pickShift(shift) {
    const p = picker.value
    if (!p) return
    if (userHasLeave(p.personId, p.date, shift) && !confirm(`${staffName(p.personId)} heeft verlof tijdens dit blok. Toch inplannen?`)) return
    picker.value = null
    error.value = ''
    try {
        await p.onPick(shift)
        await refreshWeek()
    } catch (err) {
        error.value = err?.data?.message || 'Inplannen mislukt.'
    }
}
function pickerNewShift() {
    const p = picker.value
    picker.value = null
    if (p) openNewShift(p.date)
}

async function onDayDrop(e, date) {
    const d = dragging.value
    if (!d || d.type !== 'shift') return
    e.preventDefault()
    const copy = e.ctrlKey || e.altKey
    onDragEnd()
    const shift = weekShifts.value.find(s => s.id === d.shiftId)
    if (!shift || (shift.date === date && !copy)) return
    error.value = ''
    try {
        const res = await moveShift(shift.id, date, copy)
        const label = `blok ${shift.starts_at}–${shift.ends_at} ${copy ? 'gekopieerd' : 'verplaatst'}`
        if (copy) {
            const newId = res?.shift?.id
            if (newId) pushUndo(label, () => deleteShift(newId))
        } else {
            const oldDate = shift.date
            pushUndo(label, () => moveShift(shift.id, oldDate, false))
        }
        await refreshWeek()
    } catch (err) {
        error.value = err?.data?.message || 'Verplaatsen mislukt.'
    }
}

// ─── Shift-modal ────────────────────────────────────────────────────────────
function openNewShift(date) { activeShiftDate.value = date; activeShift.value = null; shiftError.value = ''; shiftModalOpen.value = true }
function openEditShift(date, shift) { activeShiftDate.value = date; activeShift.value = shift; shiftError.value = ''; shiftModalOpen.value = true }

function syncActiveShift() {
    // Houd de geopende shift in de modal gelijk met de herladen weekdata.
    if (activeShift.value?.id) {
        activeShift.value = weekShifts.value.find(s => s.id === activeShift.value.id) || null
        if (!activeShift.value) shiftModalOpen.value = false
    }
}

async function handleShiftSubmit(payload) {
    shiftSaving.value = true; shiftError.value = ''
    try {
        if (activeShift.value?.id) {
            await updateShift(activeShift.value.id, payload)
        } else {
            await createShift({ date: activeShiftDate.value, ...payload })
        }
        await loadWeek()
        if (activeShift.value?.id) syncActiveShift()
        else shiftModalOpen.value = false
    } catch (err) {
        shiftError.value = err?.data?.message || 'Opslaan mislukt.'
    } finally {
        shiftSaving.value = false
    }
}
async function handleShiftDelete() {
    if (!activeShift.value?.id) return
    if (!confirm('Dit blok verwijderen?')) return
    shiftSaving.value = true; shiftError.value = ''
    try {
        await deleteShift(activeShift.value.id)
        shiftModalOpen.value = false
        await loadWeek()
    } catch (err) {
        shiftError.value = err?.data?.message || 'Verwijderen mislukt.'
    } finally {
        shiftSaving.value = false
    }
}
async function handleAddAssignment(userId) {
    if (!activeShift.value?.id) return
    assignmentBusy.value = true; shiftError.value = ''
    try {
        await addAssignment(activeShift.value.id, userId)
        await loadWeek(); syncActiveShift()
    } catch (err) {
        shiftError.value = err?.data?.message || 'Toewijzen mislukt.'
    } finally {
        assignmentBusy.value = false
    }
}
async function handleRemoveAssignment(assignmentId) {
    assignmentBusy.value = true; shiftError.value = ''
    try {
        await removeAssignment(assignmentId)
        await loadWeek(); syncActiveShift()
    } catch (err) {
        shiftError.value = err?.data?.message || 'Verwijderen mislukt.'
    } finally {
        assignmentBusy.value = false
    }
}

// ─── Verlof ─────────────────────────────────────────────────────────────────
async function loadLeave() {
    leaveLoading.value = true; error.value = ''
    try {
        const res = await fetchLeaveRequests()
        leaveRequests.value = res.data || []
        leavePendingCount.value = res.pending_count || 0
        leaveTypes.value = res.types || []
    } catch (err) {
        error.value = err?.data?.message || 'Kon verlofaanvragen niet laden.'
    } finally {
        leaveLoading.value = false
    }
}

function replaceLeave(item) {
    const exists = leaveRequests.value.some(r => r.id === item.id)
    leaveRequests.value = exists
        ? leaveRequests.value.map(r => (r.id === item.id ? item : r))
        : [item, ...leaveRequests.value]
    leavePendingCount.value = leaveRequests.value.filter(r => r.status === 'pending').length
}
function flash(msg, ms = 3500) {
    success.value = msg
    setTimeout(() => (success.value = ''), ms)
}
function removedLabel(n) {
    return n > 0 ? ` Uit ${n} shift(en) gehaald.` : ''
}

function openNewLeave() { activeLeave.value = null; leaveError.value = ''; leaveModalOpen.value = true }
function openEditLeave(req) { activeLeave.value = req; leaveError.value = ''; leaveModalOpen.value = true }

async function handleLeaveSubmit(payload) {
    leaveSaving.value = true; leaveError.value = ''
    try {
        const res = activeLeave.value?.id
            ? await updateLeave(activeLeave.value.id, payload)
            : await createLeave(payload)
        for (const item of (res.items || [res.data])) replaceLeave(item)
        leaveModalOpen.value = false
        const n = res.items?.length || 1
        flash((activeLeave.value?.id ? 'Verlof bijgewerkt.' : (n > 1 ? `${n} verlofperiodes toegevoegd.` : 'Verlof toegevoegd.')) + removedLabel(res.removed))
        if (weekDays.value.length) loadWeek()
    } catch (err) {
        leaveError.value = err?.data?.message || 'Opslaan mislukt.'
    } finally {
        leaveSaving.value = false
    }
}

async function doCancelLeave(req) {
    if (!confirm(`Verlof van ${req.staff_name} (${req.period_label}) intrekken? Shiften worden niet automatisch opnieuw ingevuld.`)) return
    leaveBusyId.value = req.id; error.value = ''
    try {
        const res = await cancelLeave(req.id)
        replaceLeave(res.data)
        flash('Verlof ingetrokken.')
        if (weekDays.value.length) loadWeek()
    } catch (err) {
        error.value = err?.data?.message || 'Intrekken mislukt.'
    } finally {
        leaveBusyId.value = null
    }
}

// Al goedgekeurd verlof: persoon alsnog uit de botsende shiften halen.
async function clearLeaveConflicts(req) {
    if (!confirm(`${req.staff_name} uit ${req.conflict_count} shift(en) halen?`)) return
    leaveBusyId.value = req.id; error.value = ''
    try {
        const res = await updateLeave(req.id, {
            user_id: req.user_id, type: req.type, start_date: req.start_date, end_date: req.end_date,
            start_time: req.start_time, end_time: req.end_time, reason: req.reason, remove_from_shifts: true,
        })
        replaceLeave(res.data)
        flash('Klaar.' + removedLabel(res.removed))
        if (weekDays.value.length) loadWeek()
    } catch (err) {
        error.value = err?.data?.message || 'Bijwerken mislukt.'
    } finally {
        leaveBusyId.value = null
    }
}

async function reviewLeave(req, action, removeFromShifts = false) {
    if (action === 'approve' && req.conflict_count > 0 && !removeFromShifts) {
        if (!confirm(`Let op: deze periode valt samen met ${req.conflict_count} ingeplande shift(en) van ${req.staff_name}. Goedkeuren en de persoon toch ingepland laten?`)) return
    }
    leaveBusyId.value = req.id; error.value = ''; success.value = ''
    try {
        const fn = action === 'approve' ? approveLeave : rejectLeave
        const res = await fn(req.id, removeFromShifts ? { remove_from_shifts: true } : {})
        replaceLeave(res.data)
        success.value = action === 'approve' ? 'Verlof goedgekeurd.' + removedLabel(res.removed) : 'Verlof afgewezen.'
        setTimeout(() => (success.value = ''), 3000)
        // Het planningsbord toont verlofmarkeringen → herlaad indien geladen.
        if (weekDays.value.length) loadWeek()
    } catch (err) {
        error.value = err?.data?.message || 'Bijwerken mislukt.'
    } finally {
        leaveBusyId.value = null
    }
}

// ─── Init ───────────────────────────────────────────────────────────────────
async function loadBase() {
    loading.value = true; error.value = ''
    try {
        const res = await fetchRosterBase()
        roles.value = res.roles || []
        staff.value = res.staff || []
        seasons.value = res.seasons || []
    } catch (err) {
        error.value = err?.data?.message || 'Kon roostergegevens niet laden.'
    } finally {
        loading.value = false
    }
}

watch(activeTab, (tab) => {
    if (tab === 'template' && slots.value.length === 0) loadSlots()
    if (tab === 'week' && weekDays.value.length === 0) loadWeek()
    if (tab === 'leave') loadLeave()
})

onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown))

onMounted(async () => {
    window.addEventListener('keydown', onKeydown)
    await loadBase()
    // Laad het verlof-aantal zodat de tab-badge meteen klopt.
    loadLeave()
})
</script>
