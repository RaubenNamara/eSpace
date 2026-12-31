import { describe, expect, it } from 'vitest'
import { activeTabPath } from '../activeTab'
import { consoleOf } from '../role'

describe('which tab is lit', () => {
  const tabs = ['/admin/cases', '/admin/cases/new', '/admin/logs']
  it('lights only the closest page', () => {
    expect(activeTabPath('/admin/cases/new', tabs)).toBe('/admin/cases/new')
    expect(activeTabPath('/admin/cases/12', tabs)).toBe('/admin/cases')
    expect(activeTabPath('/admin/cases', tabs)).toBe('/admin/cases')
  })
  it('does not confuse addresses that only start alike', () => {
    expect(activeTabPath('/admin/logs-old', tabs)).toBeNull()
  })
})

describe('consoleOf', () => {
  it("sends the super admin to the admin's pages", () => {
    expect(consoleOf('super_admin')).toBe('admin')
    expect(consoleOf('teacher')).toBe('teacher')
    expect(consoleOf(null)).toBe('student')
  })
})
