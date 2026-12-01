/** "S.3 A" - a learner's class and stream as shown beside their name ("S.3" when there is no stream) */
export function classLabel(className?: string | null, streamName?: string | null): string {
  const c = (className || '').trim()
  const s = (streamName || '').trim()
  if (!c) return s
  return s && !c.endsWith(` ${s}`) ? `${c} ${s}` : c
}
