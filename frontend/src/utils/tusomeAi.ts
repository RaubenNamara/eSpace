/**
 * Tusome AI (the school's AI assistant, a separate service on its own server).
 * On in development; in a build only where VITE_TUSOME_AI_ENABLED=true is set.
 * VITE_TUSOME_AI_ORIGIN is its web address (the frames' messages are checked against it).
 */
export const tusomeAiEnabled = import.meta.env.DEV || import.meta.env.VITE_TUSOME_AI_ENABLED === 'true'
export const tusomeAiOrigin = String(import.meta.env.VITE_TUSOME_AI_ORIGIN || 'http://localhost:5190').replace(/\/$/, '')

const NAMES: Record<string, string> = {
  student: 'Akili AI', teacher: 'Hekima AI', hod: 'Kiongozi AI', admin: 'Busara AI', super_admin: 'Busara AI',
}
/** Tells a Tusome AI frame to use Tusome's light or dark theme (colours only). */
export function sendTusomeAiTheme(frame: HTMLIFrameElement | null | undefined, dark: boolean) {
  frame?.contentWindow?.postMessage({ source: 'tusome', type: 'theme', dark }, tusomeAiOrigin)
}

/** "&as=teacher" when an HOD who is also a teacher has switched to their teacher side, so Tusome AI
 *  meets them as that teacher (Hekima AI); the server checks the link (TusomeAiController). */
export function tusomeAiSide(auth: { userRole: string | null | undefined; user: { role?: string } | null }): string {
  return auth.user?.role === 'hod' && auth.userRole === 'teacher' ? '&as=teacher' : ''
}

/** Each role's assistant in Tusome AI. */
export const tusomeAiName = (role: string | null | undefined): string => NAMES[String(role)] ?? 'Tusome AI'
