// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { keepAiQuestions, takeAiQuestions } from '../tusomeAi'
import { parseMcqText } from '../mcqImport'

// "Send to Tusome" from Tusome AI's Create page: questions kept for the assessment builder, once
describe('questions from Tusome AI', () => {
  beforeEach(() => sessionStorage.clear())

  it('are picked up once, in the form the import box reads', () => {
    keepAiQuestions({ title: 'S.3 Chemistry test', text: '1. Which is a strong acid?\nA. Ethanoic\nB. Hydrochloric\nAnswer: B', from: 'Hekima AI' })
    const q = takeAiQuestions()
    expect(q?.title).toBe('S.3 Chemistry test')
    expect(q?.from).toBe('Hekima AI')
    const parsed = parseMcqText(q!.text)
    expect(parsed).toHaveLength(1)
    expect(parsed[0].options.find(o => o.is_correct)?.option_text).toBe('Hydrochloric')
    expect(takeAiQuestions()).toBeNull()
  })

  it('are dropped after ten minutes', () => {
    keepAiQuestions({ title: 't', text: '1. Q\nA. a\nB. b', from: 'Hekima AI' })
    vi.spyOn(Date, 'now').mockReturnValue(Date.now() + 11 * 60 * 1000)
    expect(takeAiQuestions()).toBeNull()
    vi.restoreAllMocks()
  })

  it('ignore anything that is not questions', () => {
    sessionStorage.setItem('tusome-ai-questions', 'not json')
    expect(takeAiQuestions()).toBeNull()
    sessionStorage.setItem('tusome-ai-questions', JSON.stringify({ text: '   ', at: Date.now() }))
    expect(takeAiQuestions()).toBeNull()
  })
})
