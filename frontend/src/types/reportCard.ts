export interface ReportCardConstruct {
  label: string
  score_obtained: number
  score_total: number
  weight: number
  source_type: 'assignment' | 'physical'
}

export interface ReportCardCompetency {
  category: 'LOA' | 'AOI' | 'EOC'
  percentage: number
  status: string
  performance_descriptor: string
  weight: number
  descriptor_text: string
  source_count: number
}

export interface ReportCardSubject {
  subject_id: number
  subject_name: string
  subject_code: string
  avg_weight: number
  grade: string | null
  descriptor_text: string | null
  teacher_initials: string | null
  assignments_included_count: number
  assignments_total_count: number
  constructs: ReportCardConstruct[]
  competencies: ReportCardCompetency[]
  /** false: the learner takes the subject but has no mark yet this term (ReportCardView) */
  assessed?: boolean
  teacher_name?: string | null
  /** false when an assessment due in the subject was missed: then it isn't graded */
  graded?: boolean
  /** the assessments missed (titles) */
  missed?: string[]
  /** average % of this term's marked work, and of the term before's (Progress) */
  avg_pct?: number | null
  prev_avg_pct?: number | null
}

/** One subject's term on Tusome (ReportCardView::activity) */
export interface ReportCardSubjectActivity {
  subject_id: number
  set: number
  handed_in: number
  on_time: number
  returned: number
  average: number | null
  topics_read: number
  topics_finished: number
  reading_minutes: number
  live_attended: number
  passed: number
  failed: number
  loa: number | null
  aoi: number | null
  eoc: number | null
  notes_topics: number
  notes_percent: number | null
  /** library books opened in the term */
  books_read?: number
  /** ICT Lab practicals attempted in the term (on the ICT row) */
  labs_ict?: number
  /** Virtual Lab (science) experiments attempted in the term */
  labs_science?: number
  /** library books in the subject the learner can read */
  books_available?: number
  /** how much of those books has been read (unopened books count as 0%) */
  books_percent?: number | null
  /** live classes set for the learner in the subject this term */
  live_held?: number
  /** LOA / AOI / EOC set for the learner's class (due, or done), and how many of them were done */
  set_loa?: number
  set_aoi?: number
  set_eoc?: number
  done_loa?: number
  done_aoi?: number
  done_eoc?: number
}

export interface ReportCardActivity {
  subjects: ReportCardSubjectActivity[]
  totals: Omit<ReportCardSubjectActivity, 'subject_id' | 'average' | 'loa' | 'aoi' | 'eoc' | 'notes_percent'>
  notes_percent: number | null
  books_percent?: number | null
  pass_from: number
  outcomes: { subject_id: number; outcome: string; percentage: number; tasks: number; achieved: boolean }[]
  aoi_tasks: { subject_id: number; title: string; percentage: number }[]
  /** every marked assessment of the term, online and paper, by date */
  record: { subject_id: number; title: string; kind: string; date: string; score: number | null; out_of: number | null; percentage: number | null; missed?: boolean }[]
  missed_count?: number
  days_active: number
  revision_days: number
  attendance: { present: number; absent: number } | null
}

export interface SchoolSettings {
  id: number
  school_name: string
  logo_path: string | null
  box_number: string | null
  website: string | null
  email: string | null
  phone: string | null
  motto: string | null
  address: string | null
}

export interface ReportCardAward {
  id: number
  badge_type: 'platinum' | 'gold' | 'silver' | 'bronze' | 'special'
  award_title: string
  category: string | null
  subject_name: string | null
  score: number | null
  average: number | null
}

export interface ReportCardVirtualLabResult {
  id: number
  experiment_title: string
  subject_name: string | null
  category: 'physics' | 'chemistry' | 'biology' | 'agriculture'
  score: number
  max_marks: number
  percentage: number
  teacher_comment: string | null
  completed_at: string
}

export interface ReportCard {
  id: number
  /** the term the Progress column compares with */
  previous_term?: string | null
  awards: ReportCardAward[]
  student: {
    id: number
    first_name: string
    last_name: string
    admission_number: string
    profile_photo: string | null
    gender?: string | null
    lin?: string | null
  }
  term: {
    id: number
    name: string
    academic_year: string | null
    start_date?: string
    end_date?: string
  }
  class_name: string | null
  stream_name: string | null
  class_level: string | null
  max_weight: number
  total_points: number
  overall_avg_weight: number
  performance_level: string | null
  result_category: number | null
  class_teacher_comment: string | null
  head_teacher_comment: string | null
  generated_at: string | null
  login_count: number
  /** final: made by the school; provisional: worked out now from released marks */
  status?: 'final' | 'provisional'
  activity?: ReportCardActivity
  platform?: { name: string; tagline: string }
  /** how many subjects the overall result counts (the rest were not graded: missed work) */
  graded_subjects?: number
  /** teacher view: the class teacher may write their comment */
  can_comment?: boolean
  school: SchoolSettings | null
  subjects: ReportCardSubject[]
  virtual_lab: ReportCardVirtualLabResult[]
  /** the learning outcomes assessed in the term, topic by topic, each with its descriptor */
  topic_descriptors?: { subject_id: number; subject_name: string; category?: 'LOA' | 'AOI' | 'EOC'; topic_name: string; descriptor_text: string; percentage: number; status: string }[]
}

// --- Class-wide LOA/AOI/EOC summary (Phase F) ------------------------------------------------

export type CompetencyCategoryState = 'assessed' | 'awaiting_marking' | 'awaiting_submission' | 'not_assessed'
export type ClassSummaryReportStatus = 'published' | 'ready' | 'awaiting_marking' | 'awaiting_submission' | 'not_assessed'

export interface ClassSummaryCategoryResult {
  state: CompetencyCategoryState
  percentage: number | null
  status: string | null
  performance_descriptor: string | null
  weight: number | null
  assessment_count: number
}

export interface ClassSummaryStudent {
  student_id: number
  first_name: string
  last_name: string
  admission_number: string
  categories: {
    LOA: ClassSummaryCategoryResult
    AOI: ClassSummaryCategoryResult
    EOC: ClassSummaryCategoryResult
  }
  report_status: ClassSummaryReportStatus
}

export interface ClassSummarySubjectOption {
  id: number
  name: string
}

// --- Admin cross-subject LOA/AOI/EOC reports ------------------------------------------------

export type CompetencyCategory = 'LOA' | 'AOI' | 'EOC'

export interface CompetencyListCategoryFlag {
  available: boolean
  percentage: number | null
  status: string | null
}

export interface CompetencyListStudent {
  student_id: number
  first_name: string
  last_name: string
  admission_number: string
  categories: Record<CompetencyCategory, CompetencyListCategoryFlag>
}

export interface CompetencyOverviewCategory {
  available: boolean
  assessment_count: number
  percentage: number | null
  status: string | null
  performance_descriptor: string | null
  weight: number | null
  total_marks_sum: number
  total_score_sum: number
}

export interface CompetencyStudentInfo {
  id: number
  first_name: string
  last_name: string
  admission_number: string
  class_name: string | null
  stream_name: string | null
  profile_photo?: string | null
  gender?: string | null
  lin?: string | null
}

export interface CompetencyTermInfo {
  id: number
  name: string
  academic_year: string | null
}

export interface CompetencyOverview {
  student: CompetencyStudentInfo
  term: CompetencyTermInfo
  max_weight: number
  categories: Record<CompetencyCategory, CompetencyOverviewCategory>
}

export interface CompetencyDetailRow {
  subject_id: number
  subject_name: string
  topic_id: number
  topic_name: string
  detail_text?: string
  learning_outcomes?: string[]
  percentage: number
  status: string
  descriptor: string
  descriptor_text: string
}

export interface CompetencyDetailReport {
  student: CompetencyStudentInfo
  term: CompetencyTermInfo
  category: CompetencyCategory
  class_level: string | null
  max_weight: number
  available: boolean
  summary: CompetencyOverviewCategory
  rows: CompetencyDetailRow[]
  school: SchoolSettings | null
  generated_at: string
}

export interface ReportCardListEntry {
  id: number
  term_id: number
  term_name: string
  academic_year_name: string | null
  performance_level: string | null
  total_points: number | null
  generated_at: string
}

export interface ReportCardStudentEntry {
  id: number
  first_name: string
  last_name: string
  admission_number: string
  class_id?: number
  report_card_id: number | null
  performance_level: string | null
  total_points: number | null
}

/** One learner's marks for a term or a whole academic year (GET /admin/reports/students/{id}/marks) */
export interface MarksReportItem {
  term_id: number
  date: string
  title: string
  kind: string
  score: number | null
  out_of: number | null
  percentage: number | null
  missed: boolean
  /** the curriculum topic(s) and theme(s) it was set on, when linked */
  topic?: string | null
  theme?: string | null
}

export interface MarksReportTermResult {
  count: number
  missed: number
  avg_pct: number | null
  avg_weight: number | null
  grade: string | null
  graded: boolean
  /** the subject's average % in the term before this one */
  prev_avg_pct?: number | null
}

export interface MarksReportSubject {
  subject_id: number
  subject_name: string
  teacher_initials: string | null
  terms: Record<number, MarksReportTermResult>
  year: { count: number; avg_pct: number; avg_weight: number; grade: string } | null
  items: MarksReportItem[]
}

export interface MarksReport {
  scope: 'term' | 'year'
  title: string
  student: CompetencyStudentInfo
  class_name: string | null
  stream_name: string | null
  class_level: string | null
  max_weight: number
  school: SchoolSettings | null
  terms: { id: number; name: string; academic_year: string | null; overall_avg_weight: number | null; performance_level: string | null; graded_subjects: number; previous_term?: string | null }[]
  subjects: MarksReportSubject[]
  summary: { assessments: number; missed: number; avg_pct: number | null; avg_weight: number | null; performance_level: string | null; grade: string | null }
  pass_from: number
  generated_at: string
}
