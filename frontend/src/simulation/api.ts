// The Studio is used by teachers (/teacher/simulations) and admins (/admin/simulations): the same
// pages and dialogs, talking to the API of the area they are open in.
export const inAdminArea = (): boolean => typeof window !== 'undefined' && window.location.pathname.startsWith('/admin')

/** the API for simulations: /api/teacher/simulations or /api/admin/simulations */
export const simApi = (): string => (inAdminArea() ? '/api/admin/simulations' : '/api/teacher/simulations')

/** one simulation for the editor (an admin's list endpoint /admin/simulations/{id} is the read-only view) */
export const simEditUrl = (id: number | string): string => (inAdminArea() ? `${simApi()}/${id}/edit` : `${simApi()}/${id}`)

/** the Studio's own page */
export const simHome = (): string => (inAdminArea() ? '/admin/simulations' : '/teacher/simulations')

export const simUploadUrl = (): string => (inAdminArea() ? '/api/admin/simulations/upload-image' : '/api/teacher/enotes/upload-image')

/** where an eNote opens from the Studio's "on eNote pages" list */
export const enoteHref = (topicId: number): string => (inAdminArea() ? `/admin/notes/${topicId}` : `/teacher/enotes/builder/${topicId}`)

/**
 * What students meet on an eNote page: the published version when there is one (the draft can
 * be ahead of it), else the draft with a word that it is not published yet.
 */
export async function loadForStudentPlay(id: number | string): Promise<{ doc: unknown; title: string; subject: string; note: string }> {
  const { default: axios } = await import('axios')
  const d = (await axios.get(simEditUrl(id))).data.data
  const sim = d.simulation
  const subject = sim.subject_name || ''
  const current = (d.versions || []).find((v: any) => v.current)
  if (current && sim.has_unpublished_changes) {
    try {
      const v = (await axios.get(`${simApi()}/${sim.id}/versions/${current.id}`)).data.data
      return { doc: v.doc, title: sim.title, subject, note: `This is version ${current.version_number}, the one students see. Newer changes are saved but not published.` }
    } catch { /* fall back to the draft below */ }
  }
  return {
    doc: d.doc,
    title: sim.title,
    subject,
    note: current ? '' : 'Not published yet: students see it only after it is published and put on an eNote page.'
  }
}
