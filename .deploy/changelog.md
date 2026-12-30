# Changelog

## V015 - 2026-06-15 10:48 _(deployed op DAVID-PC)_

# PlayDrive V015 — Deploy-automation + context-structuur (port van Taxinet)

Brengt PlayDrive op exact dezelfde update-werkwijze als Taxinet: een
zelfonderhoudend deploy-systeem dat patch-zips detecteert, deployt, en de
versie, changelog en context-prompt automatisch bijwerkt.

Dit is een **infrastructuur-entry zonder applicatie-gedrag-verandering** —
er wordt geen feature-code aangeraakt. Vanaf hier krijgt elke PlayDrive-patch
een oplopend versienummer en een changelog-entry, aangeleverd als
`playdrive-update-V###.zip` met enkel de gewijzigde bestanden.

## Wat dit toevoegt

### `.deploy/` (metadata, gecommit in git)
- `version` — de waarheid voor de huidige patch-versie (nu `V015`).
- `changelog.md` — dit bestand; elke deploy voegt onderaan een entry toe.
- `context.txt` — plak-klare prompt voor een nieuwe Claude-sessie; wordt na
  elke deploy automatisch geregenereerd uit de laatste changelog-entries.
- `overview.md` — vast projectoverzicht dat in `context.txt` geïnjecteerd
  wordt, zodat de projectbeschrijving elke regeneratie overleeft.
- `README.md` — uitleg bij de map.

### `scripts/deploy/` (de automation, gecommit in git)
- `watcher.ps1` — file-watcher; draait via `npm run deploy:watch`. Kijkt naar
  `deploy/incoming/` én je Downloads-folder en triggert de deploy.
- `deploy.ps1` — de 9-staps deployer (git pull, uitpakken, backup, kopiëren,
  migrations/seeders, build, changelog/context/versie bijwerken, git commit).
  Rollt terug bij fouten.
- `git-helpers.ps1` — git-, `.env`- en `.deploy/`-helpers.
- `README.md` — handleiding.

### Aangepaste projectbestanden
- `package.json` — `deploy:watch` en `deploy:run` npm-scripts toegevoegd.
- `.gitignore` — de lokale `deploy/` werk-map (zips, backups, logs)
  uitgesloten; de scripts zelf staan in `scripts/deploy/` en zijn wél gecommit.
- `.env.example` — `APP_VERSION=0.1.0` gedocumenteerd (toont in context.txt).

## Verschil met de Taxinet-port (bewuste toevoeging)

De context-generator leest nu een optionele `.deploy/overview.md` en injecteert
die als projectoverzicht. Zonder dat bestand is het gedrag identiek aan
Taxinet. Dit voorkomt dat het PlayDrive-overzicht bij de eerste auto-deploy
overschreven zou worden.

## Afbakening

- De teller start op **V015** (verdergaand op PlayDrive's bestaande,
  niet-genummerde werk: booking-form, member-app, reservatieflow,
  backoffice-configurator). Volgende zip wordt V016.

## Wijzigingen
- `.deploy/version` (nieuw)
- `.deploy/changelog.md` (nieuw)
- `.deploy/context.txt` (nieuw)
- `.deploy/overview.md` (nieuw)
- `.deploy/README.md` (nieuw)
- `scripts/deploy/watcher.ps1` (nieuw)
- `scripts/deploy/deploy.ps1` (nieuw)
- `scripts/deploy/git-helpers.ps1` (nieuw)
- `scripts/deploy/README.md` (nieuw)
- `package.json` (deploy-scripts toegevoegd)
- `.gitignore` (`/deploy/` uitgesloten)
- `.env.example` (`APP_VERSION` gedocumenteerd)

## Migrations
Geen.

## Seeders
Geen.

## Handmatige stappen
1. Pak de zip uit in de projectroot.
2. (Optioneel) zet `APP_VERSION=0.1.0` in je `.env` zodat de app-versie in
   `context.txt` verschijnt i.p.v. "onbekend".
3. Start de watcher: in PhpStorm de npm-tab → `deploy:watch`, of in terminal
   `npm run deploy:watch`. Vanaf nu deployt elke `playdrive-update-V###.zip`
   in Downloads of `deploy/incoming/` zichzelf.

---

## V015 - 2026-06-15 13:01 _(deployed op DAVID-PC)_

# PlayDrive V015 — Deploy-automation + context-structuur (port van Taxinet)

Brengt PlayDrive op exact dezelfde update-werkwijze als Taxinet: een
zelfonderhoudend deploy-systeem dat patch-zips detecteert, deployt, en de
versie, changelog en context-prompt automatisch bijwerkt.

Dit is een **infrastructuur-entry zonder applicatie-gedrag-verandering** —
er wordt geen feature-code aangeraakt. Vanaf hier krijgt elke PlayDrive-patch
een oplopend versienummer en een changelog-entry, aangeleverd als
`playdrive-update-V###.zip` met enkel de gewijzigde bestanden.

## Wat dit toevoegt

### `.deploy/` (metadata, gecommit in git)
- `version` — de waarheid voor de huidige patch-versie (nu `V015`).
- `changelog.md` — dit bestand; elke deploy voegt onderaan een entry toe.
- `context.txt` — plak-klare prompt voor een nieuwe Claude-sessie; wordt na
  elke deploy automatisch geregenereerd uit de laatste changelog-entries.
- `overview.md` — vast projectoverzicht dat in `context.txt` geïnjecteerd
  wordt, zodat de projectbeschrijving elke regeneratie overleeft.
- `README.md` — uitleg bij de map.

### `scripts/deploy/` (de automation, gecommit in git)
- `watcher.ps1` — file-watcher; draait via `npm run deploy:watch`. Kijkt naar
  `deploy/incoming/` én je Downloads-folder en triggert de deploy.
- `deploy.ps1` — de 9-staps deployer (git pull, uitpakken, backup, kopiëren,
  migrations/seeders, build, changelog/context/versie bijwerken, git commit).
  Rollt terug bij fouten.
- `git-helpers.ps1` — git-, `.env`- en `.deploy/`-helpers.
- `README.md` — handleiding.

### Aangepaste projectbestanden
- `package.json` — `deploy:watch` en `deploy:run` npm-scripts toegevoegd.
- `.gitignore` — de lokale `deploy/` werk-map (zips, backups, logs)
  uitgesloten; de scripts zelf staan in `scripts/deploy/` en zijn wél gecommit.
- `.env.example` — `APP_VERSION=0.1.0` gedocumenteerd (toont in context.txt).

## Verschil met de Taxinet-port (bewuste toevoeging)

De context-generator leest nu een optionele `.deploy/overview.md` en injecteert
die als projectoverzicht. Zonder dat bestand is het gedrag identiek aan
Taxinet. Dit voorkomt dat het PlayDrive-overzicht bij de eerste auto-deploy
overschreven zou worden.

## Afbakening

- De teller start op **V015** (verdergaand op PlayDrive's bestaande,
  niet-genummerde werk: booking-form, member-app, reservatieflow,
  backoffice-configurator). Volgende zip wordt V016.

## Wijzigingen
- `.deploy/version` (nieuw)
- `.deploy/changelog.md` (nieuw)
- `.deploy/context.txt` (nieuw)
- `.deploy/overview.md` (nieuw)
- `.deploy/README.md` (nieuw)
- `scripts/deploy/watcher.ps1` (nieuw)
- `scripts/deploy/deploy.ps1` (nieuw)
- `scripts/deploy/git-helpers.ps1` (nieuw)
- `scripts/deploy/README.md` (nieuw)
- `package.json` (deploy-scripts toegevoegd)
- `.gitignore` (`/deploy/` uitgesloten)
- `.env.example` (`APP_VERSION` gedocumenteerd)

## Migrations
Geen.

## Seeders
Geen.

## Handmatige stappen
1. Pak de zip uit in de projectroot.
2. (Optioneel) zet `APP_VERSION=0.1.0` in je `.env` zodat de app-versie in
   `context.txt` verschijnt i.p.v. "onbekend".
3. Start de watcher: in PhpStorm de npm-tab → `deploy:watch`, of in terminal
   `npm run deploy:watch`. Vanaf nu deployt elke `playdrive-update-V###.zip`
   in Downloads of `deploy/incoming/` zichzelf.



---

## V016 - 2026-06-15 13:18 _(deployed op DAVID-PC)_

# PlayDrive V016 — Uurroosters (algemeen weekrooster + wekelijkse shiften)

Nieuw personeels-uurrooster in de backoffice, in dezelfde geest als het
Taxinet-systeem maar PlayDrive-native (medewerkers = `users`, geen
chauffeurs/voertuigen) en gemodelleerd naar het bestaande openingsuren-patroon
(weekdag-template + concrete afwijkingen).

## Concept

1. **Algemeen uurrooster** — per medewerker stel je een terugkerend weekrooster
   in: tijdblokken per weekdag (meerdere blokken per dag mogelijk, bv.
   09:00-12:00 én 13:00-17:00). Dit is de bron van waarheid.

2. **Weekplanning** — voor een concrete week genereer je de shiften uit dat
   rooster en pas je ze daarna vrij aan: tijden wijzigen, shift verwijderen,
   extra shift toevoegen. Aanpassingen blijven behouden: de generator raakt
   enkel dagen aan die nog géén shift hebben. Een uit-template-shift die je
   wijzigt wordt gemarkeerd (`is_edited`) en wordt door regeneratie met rust
   gelaten. "Reset week" zet een week terug gelijk aan het algemene rooster.

De weekplanning toont per medewerker een rij met de 7 dagen, het weektotaal aan
uren, en een kleurcode: blauw = uit rooster, oranje = aangepast, paars =
handmatig toegevoegd.

## Datamodel

- `roster_templates` — (tenant_id, user_id, weekday 1-7, block_index) uniek;
  `starts_at`/`ends_at` als TIME, optioneel `label`.
- `roster_shifts` — (tenant_id, user_id, date) met `starts_at`/`ends_at` (TIME),
  `status`, `source` (template|manual), `is_edited`, `note`.

Tijden lokaal als TIME (zoals `opening_hours`) — geen UTC-conversie nodig.
Geen foreign keys (MyISAM/InnoDB-compatibel).

## Afbakening (bewust niet in deze eerste versie)

Taxinet heeft hier bovenop nog: drag-and-drop planningsbord, audit-log,
shift-voorstellen, conflict-/waarschuwingsdialogen en voertuig-/rit-koppeling.
Die zijn hier weggelaten om een werkbare basis snel te leveren. Ook een
horizon-vooruit-generatie (Taxinet genereert 12 weken vooruit) is bewust
vervangen door genereren-per-week-op-aanvraag — eenvoudiger en voorspelbaarder.
Max-uren-bewaking ontbreekt (het weektotaal wordt wel getoond). Allemaal
kandidaten voor een vervolg-zip.

## Wijzigingen

### Nieuw — backend
- `database/migrations/2026_06_15_120000_create_roster_tables.php`
- `app/Models/RosterTemplate.php`
- `app/Models/RosterShift.php`
- `app/Services/RosterService.php` — template opslaan, week genereren
  (met respect voor handmatige aanpassingen), week resetten.
- `app/Http/Controllers/Api/Backoffice/RosterController.php`

### Nieuw — frontend (backoffice-module `rosters`)
- `resources/js/apps/backoffice/modules/rosters/services/rosterApi.js`
- `resources/js/apps/backoffice/modules/rosters/components/ShiftFormModal.vue`
- `resources/js/apps/backoffice/modules/rosters/pages/RostersPage.vue`

### Aangepast
- `routes/backoffice-api.php` — RosterController + 8 routes onder
  `backoffice.auth` (`/rosters`, `/rosters/template`, `/rosters/week`,
  `/rosters/week/generate`, `/rosters/week/reset`, `/rosters/shifts`,
  `/rosters/shifts/{shift}` put+delete).
- `resources/js/apps/backoffice/router/index.js` — route `/rosters`.
- `resources/js/apps/backoffice/App.vue` — navigatie-item "Uurroosters"
  (groep Beheer).

## Migrations

```
php artisan migrate
```

Maakt `roster_templates` en `roster_shifts` aan.

## Seeders

Geen.

## Handmatige stappen

1. Migratie draaien (zie boven).
2. Frontend herbouwen:
   ```
   npm run build
   ```
3. Backoffice → "Uurroosters". Stel eerst per medewerker het algemene rooster
   in, ga dan naar "Weekplanning" en klik "Genereer uit rooster".


---

## V017 - 2026-06-15 15:53 _(deployed op DAVID-PC)_

# PlayDrive V017 — Uurroosters herwerkt naar slot-model (rollen, seizoenen, weekbord)

Herwerking van het uurrooster van "blok-per-persoon" (V016) naar een
slot-gebaseerd model: de zaak bepaalt per dag welke shift-slots er zijn, en die
vul je met mensen in. Periode-afhankelijk via de bestaande seizoenen, zodat een
vakantierooster zichzelf activeert.

## Concept

1. **Rollen** — beheerde lijst per tenant (bar, onthaal, VR-zone…), met kleur en
   actief/inactief i.p.v. verwijderen (historische shiften behouden hun rol).

2. **Algemeen rooster = shift-slots per seizoen × weekdag.** Elk slot draagt:
   tijd van–tot, één rol, optioneel een gewenst aantal personen, en een staand
   commentaar. Standaard-invullers (0…N) kunnen per slot gezet worden. Het
   vakantieseizoen is gewoon een eigen set slots.

3. **Weekplanning** rolt de slots uit naar de concrete week. Per dag wordt het
   actieve seizoen bepaald uit `RegionSeason` (zelfde priority-conventie als de
   openingsuren; een week mag over een seizoensgrens lopen). Je vult de blokken
   met mensen in (toewijzing = persoon-in-blok, de rol volgt uit het blok). Bij
   een gewenst aantal toont het bord "x van y", anders gewoon het aantal
   ingevulde personen. Eenmalige dagnotitie bovenop het staande commentaar.

Genereren raakt enkel dagen aan die nog géén shift hebben → weekaanpassingen
blijven behouden. "Reset week" wist de week en rolt opnieuw uit. Bij genereren
worden de slotvelden op de shift gesnapshot, zodat een al geplande week niet
verschuift als je het sjabloon later wijzigt. Standaard-invullers worden bij
genereren automatisch toegewezen.

## Datamodel (5 tabellen)

- `roster_roles` — rollen (naam, kleur, sort, actief).
- `roster_slots` — algemeen rooster: season_key × weekdag, role_id?, tijd,
  desired_count?, comment?.
- `roster_slot_defaults` — standaard-invullers per slot.
- `roster_shifts` — uitgerolde blokken per dag (gesnapshotte slotvelden +
  date, season_key, note, source, status).
- `roster_assignments` — persoon-in-blok (source template|manual).

Tijden lokaal als TIME. Geen foreign keys (MyISAM/InnoDB-compatibel).

## Belangrijk: schone herwerking van V016

De V016-tabellen `roster_templates` en `roster_shifts` (oud schema) worden door
de migratie **gedropt** en vervangen. Dit gaat ervan uit dat V016 nog niet in
productie met echte data draaide. Draaide het wel met data die je wil bewaren,
deploy deze zip dan NIET zomaar — laat het me weten, dan lever ik een
ompluis-migratie i.p.v. een drop.

De volgende PHP/JS-bestanden worden overschreven (zelfde paden): `RosterShift`
(model), `RosterService`, `RosterController`, `rosterApi.js`, `RostersPage.vue`,
plus `routes/backoffice-api.php`, `router/index.js`, `App.vue`.

## Wijzigingen

### Nieuw — backend
- `database/migrations/2026_06_15_130000_rework_roster_to_slots.php`
- `app/Models/RosterRole.php`
- `app/Models/RosterSlot.php`
- `app/Models/RosterSlotDefault.php`
- `app/Models/RosterAssignment.php`
- `app/Http/Controllers/Api/Backoffice/RosterRoleController.php`

### Herwerkt — backend
- `app/Models/RosterShift.php` (nieuw schema)
- `app/Services/RosterService.php` (seizoen-resolutie + slot-generatie)
- `app/Http/Controllers/Api/Backoffice/RosterController.php` (slots, week,
  shiften, toewijzingen)

### Nieuw — frontend
- `resources/js/apps/backoffice/modules/rosters/components/RoleFormModal.vue`
- `resources/js/apps/backoffice/modules/rosters/components/SlotFormModal.vue`
- `resources/js/apps/backoffice/modules/rosters/components/ShiftEditModal.vue`

### Herwerkt — frontend
- `resources/js/apps/backoffice/modules/rosters/services/rosterApi.js`
- `resources/js/apps/backoffice/modules/rosters/pages/RostersPage.vue` (3 tabs:
  Rollen, Algemeen rooster, Weekplanning)

### Aangepast
- `routes/backoffice-api.php` — RosterRoleController + herwerkte RosterController-routes.
- `resources/js/apps/backoffice/router/index.js` — route `/rosters`.
- `resources/js/apps/backoffice/App.vue` — nav-item "Uurroosters" (Beheer).

## Migrations

```
php artisan migrate
```

Dropt de V016-tabellen en maakt de 5 nieuwe tabellen aan.

## Seeders

Geen.

## Handmatige stappen

1. Migratie draaien (zie boven) en frontend herbouwen (`npm run build`).
2. **Restanten van V016 opruimen** — als je V016 al had uitgepakt/gedeployd,
   verwijder deze twee nu verweesde bestanden (het deploy-systeem verwijdert
   zelf nooit bestanden):
   - `app/Models/RosterTemplate.php`
   - `resources/js/apps/backoffice/modules/rosters/components/ShiftFormModal.vue`
   Liet je V016 ongedeployd, dan bestaan ze niet en hoef je niets te doen.
3. Backoffice → "Uurroosters": maak eerst rollen aan, stel per seizoen het
   algemene rooster (slots) in, ga dan naar "Weekplanning" → "Genereer uit
   rooster" en vul de blokken met mensen.

## Niet te valideren in mijn omgeving

PHP/Composer draaien hier niet, dus de migratie en de seizoen-resolutie tegen je
echte `RegionSeason`-data kon ik niet uitvoeren — graag even aftoetsen na deploy.
De frontend is wél echt gecompileerd (alle SFC's + JS).


---

## V018 - 2026-06-16 14:36 _(deployed op DAVID-PC)_

# PlayDrive V018 — Rooster in de staff-app (eigen shiften zichtbaar)

Personeel kan vanaf nu het uurrooster zien in de staff-app. Read-only: plannen
blijft in de backoffice (V017), de medewerker ziet enkel de **eigen** shiften
(blokken waarin hij/zij is toegewezen).

## Wat dit toevoegt

### Nieuwe "Rooster"-tab (5e item in de onderbalk)
Een weekoverzicht van je eigen shiften. Per shift: tijd + duur, de rol (met
kleur), staand commentaar + eventuele dagnotitie, en de collega's in hetzelfde
blok. Vorige/volgende week + "Naar deze week", en een weektotaal (aantal
shiften + totaal uren). Lege week → nette lege staat. Mobielvriendelijk: enkel
dagen waarop je werkt worden getoond.

### Dashboard-kaart "Mijn shift"
Op het dashboard verschijnt onder de datumkiezer een kaart met je shift(en) voor
de geselecteerde dag (dezelfde dag-navigatie als de rest van het dashboard).

## Datamodel

Geen wijzigingen. Leest de bestaande V017-tabellen `roster_shifts` en
`roster_assignments` (toewijzing = persoon-in-blok). **Geen migratie nodig.**

## Hoe het werkt

- `GET /api/staff/roster?week_start=YYYY-MM-DD` → eigen shiften van de ingelogde
  medewerker, gegroepeerd per dag, met weektotaal. `week_start` wordt
  server-side genormaliseerd naar de maandag van die week (via `RosterService`).
- De ingelogde medewerker komt uit de bestaande `staff.auth`-sessie
  (`staff_user`); enkel shiften waarin die user is toegewezen worden getoond.
- Het dashboard-endpoint kreeg er een `my_shifts`-blok bij voor de
  geselecteerde dag.
- Overnacht-shiften (eind < start) worden correct doorgeteld bij de duur.

## Wijzigingen

### Nieuw — backend
- `app/Http/Controllers/Api/Staff/RosterController.php`

### Nieuw — frontend
- `resources/js/apps/staff/stores/rosterStore.js`
- `resources/js/apps/staff/pages/RosterPage.vue`
- `resources/js/apps/staff/components/dashboard/StaffRosterCard.vue`

### Aangepast — backend
- `routes/staff-api.php` — `GET /api/staff/roster` onder `staff.auth`.
- `app/Http/Controllers/Api/Staff/DashboardController.php` — `my_shifts`-blok
  + roster-helpers (`shiftMinutes`, `shiftDurationLabel`, `hm`).

### Aangepast — frontend
- `resources/js/apps/staff/router/index.js` — route `/roster`.
- `resources/js/apps/staff/layouts/StaffLayout.vue` — nav-item "Rooster"
  (onderbalk nu `grid-cols-5`) + headertitel.
- `resources/js/apps/staff/pages/DashboardPage.vue` — rendert `StaffRosterCard`.

## Migrations

Geen.

## Seeders

Geen.

## Handmatige stappen

1. Pak de zip uit in de projectroot.
2. Frontend herbouwen:
   ```
   npm run build
   ```
3. Staff-app openen → tab **Rooster**. Zorg dat er in de backoffice (V017) een
   week is uitgerold en dat de ingelogde medewerker in minstens één blok is
   toegewezen, anders is de week leeg.

## Niet te valideren in mijn omgeving

PHP/Composer en npm draaien hier niet, dus de query tegen je echte
`roster_*`-data en de frontend-build kon ik niet uitvoeren — graag even
aftoetsen na deploy. De wijzigingen raken geen DB-schema, dus het risico is
beperkt tot weergave.


---

## V019 - 2026-06-16 15:15 _(deployed op DAVID-PC)_

# PlayDrive V019 — Verlofaanvragen + namen in algemeen rooster

Twee dingen: medewerkers kunnen verlof aanvragen in de staff-app, de backoffice
keurt goed/af en krijgt een **visuele conflictmelding** wanneer het verlof
samenvalt met ingeplande shiften. Daarnaast tonen we in het algemene rooster nu
de **namen** van de vaste invullers i.p.v. enkel het aantal.

## 1. Verlof

### Staff-app (tab Rooster → "Verlof")
De Rooster-tab kreeg bovenaan een schakelaar **Mijn shiften / Verlof**. Onder
Verlof: een aanvraagformulier (van–tot + optionele reden) en een lijst van je
eigen aanvragen met status (In afwachting / Goedgekeurd / Afgewezen /
Ingetrokken). Een lopende of goedgekeurde aanvraag kan je intrekken. Bij een
aanvraag die samenvalt met je eigen ingeplande shiften zie je een subtiele hint.

### Backoffice (Uurroosters → tab "Verlof")
Nieuwe tab met alle aanvragen, openstaande eerst, met een teller-badge op de tab
zolang er aanvragen wachten. Per aanvraag: persoon, periode, reden en
Goedkeuren/Afwijzen. **Conflictmelding:** valt de periode samen met shiften
waarin die persoon al is ingepland, dan toont de aanvraag een rode waarschuwing
met de exacte botsende shiften (datum · tijd · rol), en goedkeuren vraagt een
extra bevestiging.

### Weekplanning-bord
Een toegewezen persoon met (aangevraagd of goedgekeurd) verlof in die periode
wordt op het bord **rood doorstreept** weergegeven, zodat je het conflict ook in
context ziet tijdens het plannen.

## 2. Namen in het algemeen rooster

In de tab "Algemeen rooster" toont elk slot nu "Vast: An, Bram" i.p.v.
"2 vast" — de werkelijke namen van de standaard-invullers.

## Datamodel

Nieuwe tabel `leave_requests` (tenant_id, user_id, start_date, end_date, reason,
status, reviewed_by, reviewed_at, review_note). Geen foreign keys
(MyISAM/InnoDB-compatibel). De roster-tabellen blijven ongewijzigd.

## Wijzigingen

### Nieuw — backend
- `database/migrations/2026_06_16_120000_create_leave_requests_table.php`
- `app/Models/LeaveRequest.php`
- `app/Http/Controllers/Api/Staff/LeaveController.php`
- `app/Http/Controllers/Api/Backoffice/RosterLeaveController.php`

### Nieuw — frontend
- `resources/js/apps/staff/stores/leaveStore.js`

### Aangepast — backend
- `routes/staff-api.php` — `GET/POST /api/staff/leave`, `DELETE /api/staff/leave/{leave}`.
- `routes/backoffice-api.php` — `GET /roster-leave`, `POST /roster-leave/{leave}/approve|reject`.
- `app/Http/Controllers/Api/Backoffice/RosterController.php` — week-payload
  bevat nu `leaves` (overlappend verlof) voor de bordmarkering.

### Aangepast — frontend
- `resources/js/apps/staff/pages/RosterPage.vue` — Shiften/Verlof-schakelaar +
  verlofformulier en -lijst.
- `resources/js/apps/backoffice/modules/rosters/services/rosterApi.js` — verlof-
  endpoints.
- `resources/js/apps/backoffice/modules/rosters/pages/RostersPage.vue` —
  Verlof-tab met conflictmelding, namen in algemeen rooster, verlofmarkering op
  het weekbord.

## Migrations

```
php artisan migrate
```

Maakt `leave_requests` aan.

## Seeders

Geen.

## Handmatige stappen

1. Pak de zip uit in de projectroot.
2. Migratie draaien (zie boven) en frontend herbouwen:
   ```
   php artisan migrate
   npm run build
   ```
3. Staff-app → Rooster → Verlof: dien een aanvraag in. Backoffice →
   Uurroosters → Verlof: keur goed/af. Plan eventueel een shift op die persoon
   in dezelfde periode om de conflictmelding te zien.

## Niet te valideren in mijn omgeving

PHP/Composer en npm draaien hier niet, dus de migratie, de conflictdetectie
tegen je echte roster-data en de frontend-build kon ik niet uitvoeren — graag
even aftoetsen na deploy.


---

## V020 - 2026-06-16 15:23 _(deployed op DAVID-PC)_

# PlayDrive V020 — Uren-overzicht per medewerker (algemeen + weekplanning)

Twee nieuwe overzichtjes in de backoffice-roostermodule die tonen hoeveel uren
elke medewerker moet werken:

- **Algemeen rooster** — onder het slot-rooster verschijnt "Uren per medewerker
  · per week volgens dit rooster": de som van de slot-uren waar elke persoon als
  vaste invuller staat, opgeteld over de hele week voor het gekozen seizoen.
- **Weekplanning** — onder het weekbord verschijnt "Uren per medewerker ·
  ingepland deze week": de som van de uren van alle shiften waarin de persoon in
  die concrete week is toegewezen.

Beide tonen ook een weektotaal en sorteren aflopend op uren. Volledig berekend
uit de data die de bestaande endpoints al teruggeven — **geen backend- of
DB-wijziging**.

## Wijzigingen

### Aangepast — frontend
- `resources/js/apps/backoffice/modules/rosters/pages/RostersPage.vue` —
  uren-helpers (`durationMinutes`, `hoursLabel`) + `templateHours` /
  `weekHours`-computeds, en een overzichtssectie in beide tabs.

## Migrations

Geen.

## Seeders

Geen.

## Handmatige stappen

1. Pak de zip uit in de projectroot.
2. Frontend herbouwen:
   ```
   npm run build
   ```
3. Backoffice → Uurroosters → "Algemeen rooster" en "Weekplanning": het
   uren-overzicht staat onderaan elke tab.

## Opmerking

Dit bouwt voort op V019 (verlof). Zorg dat V019 gedeployed is voor je V020
toepast, anders ontbreekt de rest van de gewijzigde `RostersPage.vue`.

Overnacht-shiften (eindtijd vóór begintijd) worden correct doorgeteld. De uren
in de weekplanning tellen iedereen die is toegewezen, ook wie verlof heeft —
de verlofmarkering blijft apart zichtbaar op het bord.


---

## V021 - 2026-10-22 _(uitgerold via Playmix Ops)_

# PlayDrive V021 — Backoffice in frontdesk-stijl

Eerste versie die via Playmix Ops ("Commit, push & deploy") uitgerold wordt.
(De wijzigingen van 12–13 oktober — deploy naar Hetzner, publieke inzendingen,
dagtotalen naar de boekhouding — zijn nog als V020 gecommit.)

## Wijzigingen

- `resources/js/apps/backoffice/components/BackofficeLoginCard.vue` — inlogscherm
  identiek aan de frontdesk (achtergrond, kaart, velden, knop, animaties),
  met "Backoffice · tenant"; respecteert prefers-reduced-motion.
- `resources/js/shared/layouts/AppShell.vue` — header met verloop + logo +
  label, zoekveld voor modules (Enter opent de eerste match), zijbalk met
  iconen en frontdesk-knopstijl (inklapbaar op kleine schermen), statusbalk
  onderaan zoals de frontdesk (klok, versie, tenant, gebruiker, Uitloggen).
  Nieuwe optionele props: `logoUrl`, `tenantLabel`, `searchable`; per
  menu-item optioneel `icon` en `badge`. Admin en portal krijgen dezelfde
  look zonder aanpassing.
- `resources/js/apps/backoffice/App.vue` — heroicons per menu-item, logo,
  tenantnaam, zoekveld aan.
- `vite.config.js` — `VITE_APP_VERSION` valt terug op `PATCH_VERSION` uit .env,
  zodat de statusbalk (frontdesk + backoffice) de echte versie toont
  i.p.v. "v?". Het deployscript zet PATCH_VERSION vóór de build gelijk met
  `.deploy/version`.

## Migrations

Geen.

## Seeders

Geen.

## Handmatige stappen

Geen — Playmix Ops: Commit, push & deploy (de server bouwt zelf).


---

## V022 - 2026-10-22 _(uitgerold via Playmix Ops)_

# PlayDrive V022 — Mailassistent V1 (concepten + review)

Nieuwe backoffice-module **Beheer → Mailassistent**: haalt klantmails op uit de
mailbox van de zaak (IMAP), laat Claude een concept-antwoord opstellen met de
gegevens uit Playdrive, en verstuurt pas na goedkeuring (SMTP, in dezelfde
mailthread, kopie in Verzonden). Er wordt in deze versie nooit automatisch
verstuurd.

## Wijzigingen

### Backend
- `database/migrations/2026_10_22_100000_create_mail_assistant_tables.php` —
  `mail_assistant_settings`, `mail_assistant_messages`, `mail_assistant_faqs`.
- `app/Models/MailAssistantSetting.php`, `MailAssistantMessage.php`, `MailAssistantFaq.php`
  (wachtwoorden met `encrypted` cast).
- `app/Domain/MailAssistant/`
  - `ImapClient.php` — eigen IMAP-client over een socket (geen ext-imap/package):
    LOGIN, LIST, SELECT, UID SEARCH/FETCH/STORE, APPEND. Mails worden niet als gelezen gemarkeerd.
  - `MimeMessage.php` — MIME-parser (multipart, base64/QP, charsets, RFC 2047),
    herkenning van automatische berichten/nieuwsbrieven, geciteerde tekst wegknippen.
  - `MailboxFetcher.php` — nieuwe mails ophalen (eerste keer: laatste N dagen), bewaren, concept laten opstellen.
  - `ContextBuilder.php` — openingsuren per dag (uitzondering > vakantie > regulier, 75 dagen),
    producten + prijzen, event types/verblijfs-/cateringopties, kennisbank, account + lidmaatschap,
    vouchers waarvan de code in de mail staat, eerdere mails van dezelfde afzender.
  - `ReplyDrafter.php` — Claude API (JSON: categorie, zekerheid, antwoord, gebruikte bronnen, waarschuwingen).
  - `ReplySender.php` — versturen via SMTP met In-Reply-To/References, kopie in Verzonden, origineel \Answered.
  - `MailCategories.php` — vaste categorieën; klacht, annulering en terugbetaling zijn altijd manueel.
- `app/Console/Commands/MailAssistantFetchCommand.php` — `mail-assistant:fetch` (`--tenant=`, `--no-draft`).
- `routes/console.php` — elke 2 minuten `mail-assistant:fetch`.
- `routes/backoffice-api.php` — `/api/backoffice/mail-assistant/...`.
- `config/services.php` + `.env.example` — `ANTHROPIC_API_KEY`, `ANTHROPIC_MODEL` (standaard claude-sonnet-4-5).

### Frontend (backoffice)
- `modules/mail-assistant/` — pagina met tabs Inbox · Instellingen · Kennisbank.
  Inbox: lijst per status, origineel, bewerkbaar concept, Versturen (met bevestiging),
  Opnieuw opstellen, Afgehandeld / Naar medewerker / Negeren, gebruikte gegevens,
  waarschuwingen, voortgang per categorie (x/5 zonder aanpassing), eerdere mails.
- `router/index.js`, `App.vue` — menu-item "Mailassistent" onder Beheer.

## Migrations

`php artisan migrate` (gebeurt automatisch bij de deploy).

## Seeders

Geen.

## Handmatige stappen

1. Op de server in `/var/www/playdrive/.env`: `ANTHROPIC_API_KEY=...` toevoegen
   (lokaal ook in je eigen .env om te testen), daarna `php artisan config:cache`.
2. De scheduler moet draaien (`schedule:run` elke minuut via cron) — dat is al nodig
   voor de dagtotalen.
3. Backoffice → Mailassistent → Instellingen: IMAP/SMTP invullen, opslaan,
   "Test verbinding", assistent aanzetten.


---

## V023 - 2026-10-23 _(uitgerold via Playmix Ops)_

# PlayDrive V023 — Mailassistent: "Test verbinding" bewaart eerst

- `modules/mail-assistant/components/MailSettingsTab.vue` — de knop heet nu
  "Opslaan & test verbinding" en slaat de instellingen eerst op; voordien testte
  hij de laatst opgeslagen waarden, waardoor een nieuw ingevulde mailbox als
  "nog niet ingesteld" werd gemeld.

## Migrations

Geen.

## Handmatige stappen

Geen.


---

## V024 - 2026-10-23 _(uitgerold via Playmix Ops)_

# PlayDrive V024 — Mailassistent: kennisbank importeren uit de website

- `app/Domain/MailAssistant/WebsiteImporter.php` — pagina's zoeken via de sitemap
  (WordPress `wp-sitemap.xml`, `sitemap_index.xml`, `sitemap.xml`, anders links op de homepage),
  tekst uit `<main>/<article>` zonder menu/header/footer, en Claude laten voorstellen welke
  vraag/antwoord-paren erin passen. Openingsuren, prijzen en tijdelijke meldingen worden bewust
  overgeslagen (die komen live uit Playdrive). Enkel publieke http(s)-adressen, max. 3 redirects.
- `MailAssistantController` — `POST faqs/website/pages`, `POST faqs/website/extract` (max. 6 pagina's
  per aanroep), `POST faqs/bulk`; `GET faqs` geeft ook de website van de tenant terug.
- `routes/backoffice-api.php` — de drie nieuwe routes.
- `MailKnowledgeTab.vue` + `mailAssistantApi.js` — blok "Importeren uit website": adres (standaard
  de website van de tenant) → pagina's aanvinken → voorstellen per 4 pagina's met voortgang →
  voorstellen aanpassen/aanvinken → in één keer toevoegen.

## Migrations

Geen.

## Handmatige stappen

Geen.


---

## V025 - 2026-10-26

# PlayDrive V025 — Arcade-scores uit Asphyxia (backend)

Spelers zien straks in de member-app hun scores van de rhythm-kasten (DANCERUSH, DDR, pop'n,
SDVX, NOSTALGIA). De rhythm-server in de zaak (gameinnserver) pusht met `playdrive-sync`
(asphyxia-repo, V002) naar Playdrive; Playdrive kan de LAN-server zelf niet bereiken.

- Migratie `2026_10_28_100000_create_arcade_tables` — `arcade_sources`, `arcade_players`,
  `arcade_cards`, `arcade_songs`, `arcade_scores`, `arcade_plays`.
- `POST /api/arcade/v1/sync` (Bearer-token per bron, middleware `arcade.source`) →
  `Domain/Arcade/ArcadeIngestService`: idempotent; een lagere score overschrijft nooit een hogere,
  plays uniek op `source_key`.
- Automatisch koppelen via de lidkaart (`ArcadeCardMatcher`): de UID uit Playdrive wordt omgezet
  zoals cardbridge op de kast doet (MIFARE → E004 + UID, FeliCa ongewijzigd) en vergeleken met de
  kaarten in Asphyxia. Ontkoppelt een speler zelf, dan wordt hij niet opnieuw automatisch gekoppeld.
- Member-API (`?venue=slug`): `GET /arcade`, `/arcade/scores`, `/arcade/plays`, `/arcade/ranking`,
  `POST /arcade/link` (kaartnummer of in-game ID + Asphyxia-PIN, max. 5/min),
  `DELETE /arcade/players/{id}`. Rankings tonen enkel in-game namen.
- `php artisan arcade:source <tenant> "<naam>"` — token voor een server (`--list`, `--revoke=id`).
- `resources/js/apps/member/services/api.js` — `arcadeApi`. De Stats-pagina zelf volgt na akkoord
  op de mockup.

## Migrations

`php artisan migrate` (gebeurt automatisch bij de deploy).

## Handmatige stappen

1. Op de Playdrive-server: `php artisan arcade:source <tenant-slug of id> "Asphyxia gameinnserver"` en de
   getoonde `PLAYDRIVE_TOKEN` noteren.
2. Op gameinnserver (na deploy van asphyxia V002): token in `/etc/playdrive-sync.env` zetten,
   `sudo systemctl restart playdrive-sync`.


---

---

## V026 - 2026-12-28 — eigen spellen op de toestellen

## Wat dit toevoegt

- Backoffice → Speelplekken → tab "Eigen spellen": per spel (TubeGames, ORBLES, TOP HAT DERBY, Carnihilation,
  Retro Crisis '99) aanvinken op welke toestellen het staat, met de stand per toestel.
- Testtoestel: krijgt elke nieuwe versie als eerste. De andere volgen na "Naar alle toestellen"; "Terug naar
  build X" zet overal de vorige versie terug.
- Verwijderen gebeurt enkel na uitvinken en bevestigen.
- `POST /api/arcade/v1/own-games` — gameinnserver meldt welke versies klaarstaan (zelfde token als de scores).
- `POST /api/device/v1/own-games` — Playscope meldt wat er staat en krijgt terug wat er moet staan.
- `Domain/Games/OwnGames` met de regels, `tests/Feature/OwnGamesTest`.

## Migrations

`php artisan migrate` (gebeurt automatisch bij de deploy): own_games, own_game_builds, own_game_devices, en
kolommen in arcade_sources en venue_devices.

## Handmatige stappen

1. Eerst PlayDrive uitrollen, dan asphyxia V003, dan Playscope V005.
2. In de tab "Eigen spellen" een testtoestel kiezen en de spellen aanvinken.

---

## V027 - 2026-12-28 — categorie Playmix voor de eigen spellen

## Wat dit toevoegt

- Eigen spellen (TubeGames, ORBLES, ...) komen vanzelf in de categorie "Playmix" zodra Playscope ze meldt. Naam,
  kleur en volgorde zijn aan te passen in Games; andere categorieën per spel blijven mogelijk.
- Playscope toont de categorie vanzelf, daar is geen nieuwe versie voor nodig.

## Migrations

`php artisan migrate` (gebeurt automatisch bij de deploy): zet de eigen spellen die al in de catalogus staan ook in "Playmix".

---

## V028 - 2026-12-30 — eigen spellen werken zichzelf bij

## Wat dit toevoegt

- Een nieuwe versie van een eigen spel gaat vanzelf naar alle toestellen waar het spel aangevinkt is, zodra er
  niemand speelt. "Naar alle toestellen" is niet meer nodig.
- Per spel de schakelaar "Vanzelf bijwerken" (standaard aan). Uit = het spel blijft op de huidige versie; een nieuwe
  gaat dan enkel naar het testtoestel, zoals vroeger.
- "Terug naar build X" slaat de slechte versie over; de volgende nieuwe versie komt weer vanzelf.
- `PUT /api/backoffice/own-games/{id}/auto-update`.

## Migrations

`php artisan migrate` (gebeurt automatisch bij de deploy): own_games.auto_update, standaard aan.

## Handmatige stappen

Eerst Playscope uitrollen en wachten tot de toestellen bijgewerkt zijn: oudere versies herkennen een draaiend eigen
spel op Bazzite niet altijd, en zouden het dan tijdens het spelen kunnen vervangen.
