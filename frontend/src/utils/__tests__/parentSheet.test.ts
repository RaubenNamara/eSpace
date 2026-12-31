import { describe, expect, it } from 'vitest'
import { parentField, parentMessage, readParentSheet, whatsappUrl } from '../parentSheet'

describe('parentField', () => {
  it.each([
    ['admission_number', 'admission_number'], ['Adm No.', 'admission_number'], ['Student Number', 'admission_number'], ['Reg No', 'admission_number'],
    ['Student Name', 'student_name'], ['NAMES', 'student_name'],
    ["Parent's Name", 'guardian_name'], ['Guardian', 'guardian_name'],
    ['Parent Phone', 'phone'], ['WhatsApp Number', 'phone'], ['Contact 2', 'phone'], ["Father's No.", 'phone'],
    ['Parent E-mail', 'email'], ['Relationship', 'relationship'],
    ['Class', null], ['', null], ['No', null]
  ])('%s', (heading, field) => expect(parentField(heading)).toBe(field))
})

describe('readParentSheet', () => {
  it('finds headings below a title, keeps row numbers and both numbers', () => {
    const rows = readParentSheet([
      ['S.1 PARENTS 2027'], [],
      ['No', 'Adm No', 'Names', 'Contact 1', 'Contact 2'],
      [1, '26/00001', 'Okello Amos', 772123456, '0701999888'],
      ['', '', '', '', ''],
      [2, '26/00002', 'Nabirye Grace', '', '0701999888']
    ])
    expect(rows).toEqual([
      { row: 4, admission_number: '26/00001', student_name: 'Okello Amos', phone: '772123456 / 0701999888' },
      { row: 6, admission_number: '26/00002', student_name: 'Nabirye Grace', phone: '0701999888' }
    ])
  })
  it('refuses a sheet without an admission number column', () => {
    expect(readParentSheet([['Name', 'Phone'], ['Amos', '0772']])).toBeNull()
    expect(readParentSheet([])).toBeNull()
  })
})

describe('parentMessage', () => {
  it('names the school and child, with every child of the same parent', () => {
    const m = parentMessage({ school: 'Kings College', guardian: 'Mary', children: [{ first_name: 'AMOS', link: 'https://x/1' }, { first_name: 'grace', link: 'https://x/2' }] })
    expect(m).toContain('Hello Mary, this is Kings College.')
    expect(m).toContain("Amos's weekly update")
    expect(m).toContain('https://x/2')
    expect(m).not.toContain('%')
  })
  it('leaves out a name it does not have, and says which term', () => {
    const m = parentMessage({ school: null, guardian: 'Parent', children: [{ first_name: 'Amos', link: 'l' }], term: 'Term 3 2026' })
    expect(m.startsWith('Hello, this is the school.')).toBe(true)
    expect(m).toContain('report card for Term 3 2026')
  })
  it('makes a WhatsApp address', () => expect(whatsappUrl('256772123456', 'a b&c')).toBe('https://wa.me/256772123456?text=a%20b%26c'))
})
