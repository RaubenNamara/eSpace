/**
 * Tusome AI (the school's AI assistant, a separate service on its own server).
 * On in every build unless VITE_TUSOME_AI_ENABLED=false is set, so a build made without the AI
 * settings keeps it (it vanished from live once that way). The server still turns the hand-off away
 * where TUSOME_AI_URL and TUSOME_AI_SSO_SECRET are not set.
 * VITE_TUSOME_AI_ORIGIN is its web address (the frames' messages are checked against it): the live
 * one in a build, this laptop's in development.
 */
export const tusomeAiEnabled = import.meta.env.VITE_TUSOME_AI_ENABLED !== 'false'
export const tusomeAiOrigin = String(import.meta.env.VITE_TUSOME_AI_ORIGIN
  || (import.meta.env.DEV ? 'http://localhost:5190' : 'https://ai.tusome.ug')).replace(/\/$/, '')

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
