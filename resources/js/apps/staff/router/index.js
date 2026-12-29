import { createRouter, createWebHistory } from 'vue-router'
import DashboardPage from '../pages/DashboardPage.vue'
import AgendaPage from '../pages/AgendaPage.vue'
import AgendaDayPage from '../pages/agenda/AgendaDayPage.vue'
import AgendaWeekPage from '../pages/agenda/AgendaWeekPage.vue'
import AgendaMonthPage from '../pages/agenda/AgendaMonthPage.vue'
import RosterPage from '../pages/RosterPage.vue'
import TasksPage from '../pages/TasksPage.vue'
import SettingsPage from '../pages/SettingsPage.vue'
import DevicePairPage from '../pages/DevicePairPage.vue'
import TabletsPage from '../pages/TabletsPage.vue'

export default createRouter({
  history: createWebHistory('/staff/'),
  routes: [
    { path: '/', name: 'staff.dashboard', component: DashboardPage },
    {
      path: '/agenda',
      component: AgendaPage,
      children: [
        { path: '', redirect: { name: 'staff.agenda.day' } },
        { path: 'day', name: 'staff.agenda.day', component: AgendaDayPage },
        { path: 'week', name: 'staff.agenda.week', component: AgendaWeekPage },
        { path: 'month', name: 'staff.agenda.month', component: AgendaMonthPage },
      ],
    },
    { path: '/roster', name: 'staff.roster', component: RosterPage },
    { path: '/tasks', name: 'staff.tasks', component: TasksPage },
    { path: '/settings', name: 'staff.settings', component: SettingsPage },
    // Toestel koppelen; de QR-code op Playscope/kiosk wijst naar /staff/koppel/<code>
    { path: '/koppel/:code?', name: 'staff.pair', component: DevicePairPage },
    // Tablets op een game zetten; de QR-sticker op een tablet wijst naar /staff/tablets/<id>
    { path: '/tablets/:id(\\d+)?', name: 'staff.tablets', component: TabletsPage },
  ],
})
