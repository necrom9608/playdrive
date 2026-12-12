<template>
    <div class="website-bg min-h-screen relative overflow-hidden" style="color: var(--text-main);">
        <!-- Glow orbs — identiek aan splashscreen -->
        <div class="glow-orb-blue absolute w-96 h-96 -left-20 -top-16" />
        <div class="glow-orb-purple absolute w-80 h-80 -right-16 top-[38rem]" />

        <div class="relative">

            <!-- Navigatie -->
            <header class="max-w-6xl mx-auto px-5 sm:px-8 py-6 flex flex-wrap items-center justify-between gap-4">
                <RouterLink to="/" aria-label="Playdrive home">
                    <img
                        :src="'/images/logos/logo_header.png'"
                        alt="Playdrive"
                        class="h-9 w-auto"
                        style="filter: brightness(1.1) drop-shadow(0 0 18px rgba(59,130,246,0.25))"
                    />
                </RouterLink>
                <nav aria-label="Hoofdmenu" class="hidden md:flex items-center gap-7 text-[15px]">
                    <a href="#games" class="text-slate-300 hover:text-white transition-colors">Games</a>
                    <a href="#speelzaken" class="text-slate-300 hover:text-white transition-colors">Speelzaken</a>
                    <a href="#koppelen" class="text-slate-300 hover:text-white transition-colors">Code koppelen</a>
                </nav>
                <div class="flex flex-wrap items-center gap-3">
                    <a href="/member" class="website-btn-ghost">Inloggen</a>
                    <RouterLink to="/registreren" class="website-btn-primary landing-btn">Account maken</RouterLink>
                </div>
            </header>

            <!-- Hero -->
            <section class="max-w-6xl mx-auto px-5 sm:px-8 pt-10 pb-20 flex flex-wrap items-center gap-14">
                <div class="flex-[1_1_480px] min-w-0 animate-fade-up">
                    <p class="landing-eyebrow mb-5">Jouw leisure paspoort</p>
                    <h1 class="landing-title text-4xl sm:text-5xl lg:text-[56px] leading-[1.08]">
                        Eén account voor al je games, scores en speelzaken.
                    </h1>
                    <p class="mt-6 text-lg sm:text-[19px] leading-relaxed max-w-xl" style="color: var(--text-soft);">
                        Speel thuis, in de arcade of op een event. Je games, je scores en je lidkaarten zitten allemaal in je Playdrive-account.
                    </p>
                    <div class="flex flex-wrap gap-3 mt-9">
                        <RouterLink to="/registreren" class="website-btn-primary landing-btn !px-7 !text-base">Maak gratis account</RouterLink>
                        <a href="/member" class="website-btn-ghost !px-6">Ik heb al een account</a>
                    </div>
                    <p class="mt-7 text-sm flex items-center gap-2" style="color: var(--text-soft);">
                        <QrCodeIcon class="w-[18px] h-[18px] text-blue-400 shrink-0" />
                        <span>Toont een game of arcadekast een code? <a href="#koppelen" class="text-blue-400 hover:text-blue-300">Koppel ze hier</a></span>
                    </p>
                </div>

                <!-- Paspoortkaart (illustratie) -->
                <div class="flex-[1_1_360px] max-w-md min-w-0 relative animate-fade-up" style="animation-delay: 0.1s;" aria-hidden="true">
                    <div class="website-card rounded-3xl p-7 flex flex-col gap-[18px]">
                        <div class="flex items-center gap-3.5">
                            <div class="w-[52px] h-[52px] rounded-2xl flex items-center justify-center font-bold text-lg" style="background: linear-gradient(135deg, #1e3a8a, #7e22ce);">VS</div>
                            <div class="flex-1 min-w-0">
                                <p class="text-[17px] font-semibold">Voorbeeldspeler</p>
                                <p class="text-[13px] text-slate-400 mt-0.5">Playdrive-account</p>
                            </div>
                            <span class="text-[11px] font-semibold px-2.5 py-1 rounded-full bg-green-500/10 border border-green-500/30 text-green-400">Actief</span>
                        </div>
                        <div class="h-px" style="background: linear-gradient(90deg, transparent, rgba(75,98,148,0.4), transparent)" />
                        <div class="grid grid-cols-3 gap-2.5">
                            <div v-for="stat in heroStats" :key="stat.label" class="landing-tile rounded-2xl p-3 text-center">
                                <p class="text-[22px] font-bold">{{ stat.value }}</p>
                                <p class="text-xs text-slate-400 mt-0.5">{{ stat.label }}</p>
                            </div>
                        </div>
                        <div class="landing-tile rounded-2xl p-3.5 flex items-center gap-3">
                            <div class="w-[38px] h-[38px] rounded-xl bg-amber-500/15 border border-amber-500/25 flex items-center justify-center shrink-0">
                                <TrophyIcon class="w-5 h-5 text-amber-400" />
                            </div>
                            <div class="flex-1 min-w-0">
                                <p class="text-sm text-slate-200">Nieuw record op Motocross Go!</p>
                                <p class="text-xs text-slate-400 mt-0.5">Game-INN · gisteren</p>
                            </div>
                            <span class="text-[10px] font-bold px-1.5 py-0.5 rounded-md bg-yellow-400/15 text-yellow-300 border border-yellow-400/30">#1</span>
                        </div>
                        <div class="flex items-center justify-between text-[13px]">
                            <span class="text-slate-400">Lidkaart Game-INN</span>
                            <span class="flex items-center gap-1 text-blue-400">Toon QR-code <ChevronRightIcon class="w-3.5 h-3.5" /></span>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Wat je ermee doet -->
            <section class="max-w-6xl mx-auto px-5 sm:px-8 pb-20">
                <div class="flex flex-wrap gap-5">
                    <div v-for="feature in features" :key="feature.title" class="website-card rounded-3xl p-7 flex-[1_1_300px]">
                        <div class="w-11 h-11 rounded-[14px] flex items-center justify-center" :class="feature.color">
                            <component :is="feature.icon" class="w-[22px] h-[22px]" />
                        </div>
                        <h2 class="mt-[18px] mb-2 text-xl font-semibold">{{ feature.title }}</h2>
                        <p class="text-[15px] leading-relaxed" style="color: var(--text-soft);">{{ feature.text }}</p>
                    </div>
                </div>
            </section>

            <!-- Games -->
            <section id="games" class="max-w-6xl mx-auto px-5 sm:px-8 pb-24 scroll-mt-6">
                <p class="landing-eyebrow">Playmix games</p>
                <h2 class="landing-title text-3xl sm:text-4xl mt-2.5 mb-8">Onze games</h2>
                <div class="flex flex-wrap gap-5">
                    <article v-for="game in games" :key="game.name" class="website-card rounded-3xl overflow-hidden flex flex-col flex-[1_1_250px]">
                        <div class="landing-game-head h-[150px] flex items-center justify-center px-5">
                            <h3 class="landing-title text-2xl text-center">{{ game.name }}</h3>
                        </div>
                        <div class="p-5 flex flex-col gap-3 flex-1">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap gap-1.5">
                                    <span v-for="tag in game.tags" :key="tag" class="landing-pill">{{ tag }}</span>
                                </div>
                                <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-purple-500/15 border border-purple-500/30 text-purple-300">Binnenkort</span>
                            </div>
                            <div class="flex-1" />
                            <RouterLink to="/registreren" class="website-btn-ghost w-full justify-center">
                                <BellIcon class="w-[18px] h-[18px]" />
                                Hou me op de hoogte
                            </RouterLink>
                        </div>
                    </article>
                </div>
            </section>

            <!-- Speel bij Game-INN -->
            <section id="speelzaken" class="max-w-6xl mx-auto px-5 sm:px-8 pb-24 scroll-mt-6">
                <p class="landing-eyebrow">Speelzaken met Playdrive</p>
                <h2 class="landing-title text-3xl sm:text-4xl mt-2.5 mb-8">Speel bij Game-INN</h2>
                <div class="website-card rounded-3xl p-8 flex flex-wrap gap-8 items-center">
                    <div class="flex-[1_1_320px] min-w-0 flex flex-col gap-3.5">
                        <p class="text-sm text-slate-400 flex items-center gap-1.5">
                            <MapPinIcon class="w-4 h-4" />
                            Waregem
                        </p>
                        <p class="text-[17px] leading-relaxed" style="color: var(--text-soft);">
                            Arcadekasten, VR, retroconsoles, LAN-gaming en bordspellen. Word lid en je lidkaart, abonnement en reservaties zitten meteen in je Playdrive-account.
                        </p>
                        <div class="flex flex-wrap gap-2.5 mt-1">
                            <RouterLink :to="`/join/${GAME_INN_SLUG}`" class="website-btn-primary landing-btn">Word lid</RouterLink>
                            <a href="https://game-inn.be" target="_blank" rel="noopener" class="website-btn-ghost">
                                Bekijk Game-INN
                                <ArrowTopRightOnSquareIcon class="w-4 h-4 opacity-75" />
                            </a>
                        </div>
                    </div>
                    <ul class="flex-[1_1_280px] min-w-0 grid grid-cols-2 gap-2.5">
                        <li v-for="item in venuePerks" :key="item.label" class="landing-tile rounded-2xl px-4 py-3.5 flex items-center gap-3">
                            <component :is="item.icon" class="w-5 h-5 text-blue-400 shrink-0" />
                            <span class="text-sm text-slate-200">{{ item.label }}</span>
                        </li>
                    </ul>
                </div>
            </section>

            <!-- Code koppelen -->
            <section id="koppelen" class="max-w-6xl mx-auto px-5 sm:px-8 pb-24 scroll-mt-6">
                <div class="website-card rounded-3xl p-8 flex flex-wrap items-center gap-7">
                    <div class="flex-[1_1_380px] min-w-0">
                        <div class="flex items-center gap-3 mb-2">
                            <h2 class="text-2xl font-semibold">Code op je scherm?</h2>
                            <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-purple-500/15 border border-purple-500/30 text-purple-300">Binnenkort</span>
                        </div>
                        <p class="text-[15px] leading-relaxed" style="color: var(--text-soft);">
                            Een game of arcadekast toont een code. Vul ze hier in, of scan de QR-code met je gsm, en je speelt met je eigen account.
                        </p>
                    </div>
                    <form class="flex-[1_1_340px] min-w-0 flex flex-wrap gap-2.5 items-end" @submit.prevent>
                        <div class="flex-[1_1_200px] min-w-0">
                            <label for="koppelcode" class="block text-xs uppercase tracking-wider mb-1.5" style="color: var(--text-soft); opacity: 0.8;">Koppelcode</label>
                            <input id="koppelcode" type="text" class="website-input tracking-[0.12em]" placeholder="bv. K7Q-2MX" disabled />
                        </div>
                        <button type="submit" class="website-btn-primary landing-btn" disabled>Koppelen</button>
                    </form>
                </div>
            </section>

            <!-- Footer -->
            <footer style="border-top: 1px solid rgba(75,98,148,0.2);">
                <div class="max-w-6xl mx-auto px-5 sm:px-8 py-8 flex flex-wrap items-center justify-between gap-5">
                    <div class="flex items-center gap-4">
                        <img :src="'/images/logos/logo_header.png'" alt="Playdrive" class="h-[26px] w-auto opacity-85" />
                        <span class="text-[13px] text-slate-400">© {{ year }} Playdrive · playdrive.be</span>
                    </div>
                    <nav aria-label="Footer" class="flex flex-wrap gap-6 text-sm">
                        <a href="/business" class="text-blue-400 hover:text-blue-300 inline-flex items-center gap-1.5">
                            Voor zaken en organisatoren
                            <ArrowRightIcon class="w-3.5 h-3.5" />
                        </a>
                    </nav>
                </div>
            </footer>

        </div>
    </div>
</template>

<script setup>
import {
    QrCodeIcon,
    TrophyIcon,
    ChevronRightIcon,
    RectangleStackIcon,
    ChartBarIcon,
    MapPinIcon,
    BellIcon,
    ArrowRightIcon,
    IdentificationIcon,
    CalendarDaysIcon,
    PuzzlePieceIcon,
    ComputerDesktopIcon,
    TicketIcon,
    ArrowTopRightOnSquareIcon,
} from '@heroicons/vue/24/outline'

// Slug van Game-INN (zelfde als in /join/{slug})
const GAME_INN_SLUG = 'game-inn'

const year = new Date().getFullYear()

// Illustratie in de hero — geen echte data
const heroStats = [
    { value: '2', label: 'Games' },
    { value: '14', label: 'Highscores' },
    { value: '1', label: 'Speelzaak' },
]

const features = [
    {
        title: 'Je games',
        text: 'Al je Playdrive-games in één bibliotheek, met cloud saves en achievements. Log in en speel verder waar je was.',
        icon: RectangleStackIcon,
        color: 'bg-blue-500/15 border border-blue-500/25 text-blue-400',
    },
    {
        title: 'Je scores',
        text: 'Thuis én in de speelzaak. Zie waar je staat, en krijg een seintje als iemand je record afpakt.',
        icon: ChartBarIcon,
        color: 'bg-amber-500/15 border border-amber-500/25 text-amber-400',
    },
    {
        title: 'Je speelzaken',
        text: 'Je lidkaart, abonnement en reservaties op je gsm. Eén account, ook in elke andere Playdrive-speelzaak.',
        icon: MapPinIcon,
        color: 'bg-emerald-500/15 border border-emerald-500/25 text-emerald-400',
    },
]

const games = [
    { name: 'Orbles', tags: ['Streamers'] },
    { name: 'Minipalooza', tags: ['Thuis'] },
    { name: 'Retro Crisis 99', tags: ['Arcade'] },
    { name: 'Carnihilation', tags: ['Thuis', 'Arcade'] },
    { name: 'Top Hat Derby', tags: ['Events', 'Streamers'] },
]

const venuePerks = [
    { label: 'Lidkaart in je app', icon: IdentificationIcon },
    { label: 'Online reserveren', icon: CalendarDaysIcon },
    { label: 'Abonnementen', icon: TicketIcon },
    { label: 'Arcadekasten', icon: TrophyIcon },
    { label: 'Retro, VR en LAN', icon: ComputerDesktopIcon },
    { label: 'Bordspellen', icon: PuzzlePieceIcon },
]
</script>
