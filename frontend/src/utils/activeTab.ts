/** Whether `path` is the page open now, or a parent of it. */
export const isUnder = (current: string, path: string): boolean =>
  current === path || current.startsWith(path + '/')

/**
 * The one tab to light among several: the longest address that covers the open page, so
 * "/admin/cases/new" lights "Record a case" and not "Cases" as well.
 */
export const activeTabPath = (current: string, paths: string[]): string | null =>
  paths.filter(p => isUnder(current, p)).sort((a, b) => b.length - a.length)[0] ?? null
