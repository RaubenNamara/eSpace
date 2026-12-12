import { useAuthStore } from '@/stores/auth'
import { useConfirmStore } from '@/stores/confirm'
import { useToastStore } from '@/stores/toast'

/**
 * "Log in as" from the admin's Students, Teachers and HODs pages: after a confirmation, the page
 * reloads as that person (ImpersonationController), with a "Back to admin" bar on every page.
 */
export function useLogInAs() {
  const auth = useAuthStore()
  const confirmDialog = useConfirmStore()
  const toast = useToastStore()

  return async (role: 'student' | 'teacher' | 'hod', id: number, name: string) => {
    const ok = await confirmDialog.open({
      title: `Log in as ${name}`,
      message: `You will see Tusome exactly as ${name} does. Anything you do there (submitting work, sending messages, marking) is done as them. Use "Back to admin" at the top of the page to return.`,
      confirmLabel: 'Log in as them'
    })
    if (!ok) return
    const res = await auth.impersonate(role, id)
    if (!res.success) toast.error(res.message || 'Could not log in as that user.')
  }
}
