import { ref } from 'vue'
import axios from 'axios'

// Maintenance mode - the developer portal's "Suspend Tusome" switch (backend Support\Maintenance).
// While it is on, every API call answers 503 { maintenance: true, ... }; friendlyErrors passes that
// here, and App.vue covers the app with MaintenanceScreen. The screen asks again every 30 seconds
// and reloads the page as soon as Tusome is open again. Sessions are kept, so nobody signs in again.

export interface MaintenanceState {
  on: boolean
  message: string
  until: string | null
  started_at: string | null
  /** this browser is signed in to the developer portal: the team can use Tusome during maintenance */
  bypass: boolean
}

export const maintenance = ref<MaintenanceState | null>(null)

const statusUrl = import.meta.env.BASE_URL.replace(/\/$/, '') + '/api/maintenance'
let timer = 0

/** Called with the body of a 503 { maintenance: true } answer, or the status check's answer */
export function noteMaintenance(state: Partial<MaintenanceState> | null | undefined): void {
  const wasOn = !!maintenance.value?.on && !maintenance.value.bypass
  const next: MaintenanceState | null = state?.on
    ? { on: true, message: state.message ?? '', until: state.until ?? null, started_at: state.started_at ?? null, bypass: !!state.bypass }
    : null
  maintenance.value = next
  const nowOn = !!next && !next.bypass
  if (nowOn && !timer) {
    timer = window.setInterval(checkMaintenance, 30_000)
  } else if (!nowOn && timer) {
    clearInterval(timer)
    timer = 0
  }
  // open again: start afresh, so every page loads its data instead of showing what failed
  if (wasOn && !nowOn) window.location.reload()
}

export async function checkMaintenance(): Promise<void> {
  try {
    const res = await axios.get(statusUrl, { headers: { Accept: 'application/json' } })
    noteMaintenance(res.data?.data?.maintenance)
  } catch {
    // no answer (offline, server restarting): keep things as they are and ask again later
  }
}
