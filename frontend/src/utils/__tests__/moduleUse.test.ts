import { describe, expect, it } from 'vitest'
import { HUBS } from '@/data/navHubs'
import { adviceFor, moduleOf, modulesOf, sameMenu, verdictOf, type UseNumbers } from '@/utils/moduleUse'

const n = (o: Partial<UseNumbers>): UseNumbers => ({ people: 0, returned: 0, people_before: 0, visits: 0, seconds: 0, quick: 0, stuck: 0, errors: 0, help: 0, trouble: 0, ...o })
const E = '/student/enotes'

describe('moduleOf', () => {
  it('counts a page under its menu page, the longest that fits', () => {
    expect(moduleOf('/student/enotes/12')).toBe(E)
    expect(moduleOf('/admin/cases/new')).toBe('/admin/cases/new')
    expect(moduleOf('/admin/cases')).toBe('/admin/cases')
    expect(moduleOf('/student/enotesx')).toBeNull()
    expect(moduleOf('/login')).toBeNull()
  })
  it('has every menu page once, with a name the server accepts', () => {
    for (const area of Object.keys(HUBS)) {
      const paths = modulesOf(area).map(m => m.path)
      expect(new Set(paths).size).toBe(paths.length)
      for (const p of paths) { expect(p).toMatch(/^\/[a-z]+\/[a-z-]+(\/[a-z-]+)?$/); expect(moduleOf(p)).toBe(p) }
    }
  })
})

it('knows the tabs of one menu item', () => {
  expect(sameMenu(E, '/student/listen')).toBe(true)
  expect(sameMenu(E, '/student/revision')).toBe(false)
})

describe('verdictOf', () => {
  it('says not used only after enough people and days', () => {
    expect(verdictOf(E, undefined, 40, 30)).toBe('unused')
    expect(verdictOf(E, undefined, 40, 2)).toBe('early')
    expect(verdictOf(E, undefined, 3, 30)).toBe('early')
    expect(verdictOf(E, undefined, 40, 1, 1)).toBe('unused')
    expect(verdictOf('/admin/promotion', undefined, 6, 30)).toBe('sometimes')
  })
  it('finds what is hard to use', () => {
    expect(verdictOf(E, n({ people: 20, visits: 40, trouble: 12 }), 40, 30)).toBe('hard')
    expect(verdictOf(E, n({ people: 20, visits: 40, quick: 22 }), 40, 30)).toBe('hard')
    // a quick look at the chats is how chats are used
    expect(verdictOf('/student/chat', n({ people: 20, visits: 40, quick: 30 }), 40, 30)).toBe('top')
    // two people are not a pattern
    expect(verdictOf(E, n({ people: 2, visits: 12, trouble: 12 }), 40, 30)).toBe('little')
  })
  it('separates a lot, some and hardly', () => {
    expect(verdictOf(E, n({ people: 30, visits: 90, returned: 20 }), 40, 30)).toBe('top')
    expect(verdictOf(E, n({ people: 10, visits: 30, returned: 6 }), 40, 30)).toBe('fair')
    expect(verdictOf(E, n({ people: 3, visits: 4, returned: 0 }), 40, 30)).toBe('little')
    expect(verdictOf(E, n({ people: 6, visits: 7, returned: 1 }), 40, 30)).toBe('little')
    // nobody can come back another day within one day
    expect(verdictOf(E, n({ people: 6, visits: 7 }), 40, 1, 1)).toBe('fair')
  })
})

it('explains itself in plain words', () => {
  expect(adviceFor('hard', n({ people: 9, visits: 20, errors: 8, trouble: 8 }), 40).why).toBe('In 40% of visits people met an error message.')
  expect(adviceFor('little', n({ people: 2, visits: 2 }), 40).why).toBe('Only 2 of 40 people opened it, and nobody came back another day.')
})
