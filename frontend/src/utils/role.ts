/**
 * The part of the site a role works in: the super admin's pages and addresses are the admin's
 * (/admin, /api/admin), so "/super_admin/..." never exists.
 */
export const consoleOf = (role: string | null | undefined): string =>
  role === 'super_admin' ? 'admin' : (role || 'student')
