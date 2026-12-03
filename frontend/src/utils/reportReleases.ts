// The five reports of a learner, as the admin releases them to students, teachers and HODs
// (backend ReportRelease).
export type ReportType = 'card' | 'LOA' | 'AOI' | 'EOC' | 'yearly'
export type ReportAudience = 'students' | 'teachers' | 'hods'

export const REPORT_TYPES: ReportType[] = ['card', 'LOA', 'AOI', 'EOC', 'yearly']
export const REPORT_TYPE_LABEL: Record<ReportType, string> = {
  card: 'Report card',
  LOA: 'LOA',
  AOI: 'AOI',
  EOC: 'EOC',
  yearly: 'Yearly',
}
export const REPORT_AUDIENCE_LABEL: Record<ReportAudience, string> = {
  students: 'Students',
  teachers: 'Teachers',
  hods: 'HODs',
}
