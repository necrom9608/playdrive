import axios from '@/lib/http'

export async function fetchDashboard(params = {}) {
    const { data } = await axios.get('/api/backoffice/analytics/dashboard', { params })
    return data?.data || {}
}

export async function fetchReporting(params = {}, signal = undefined) {
    const { data } = await axios.get('/api/backoffice/analytics/reporting', { params, signal })
    return data.data
}

export async function fetchWebsiteVisits(params, signal = undefined) {
    const { data } = await axios.get('/api/backoffice/analytics/website-visits', { params, signal })
    return data.data
}
