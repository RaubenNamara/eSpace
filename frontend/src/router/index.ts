import { createRouter, createWebHistory, RouteRecordRaw } from 'vue-router'
import { useAuthStore } from '../stores/auth'

// Layouts
const MainLayout = () => import('../layouts/MainLayout.vue')

// Pages
const Landing = () => import('../pages/Landing.vue')
const Guide = () => import('../pages/Guide.vue')
const Login = () => import('../pages/auth/Login.vue')

// Student Pages
const StudentDashboard = () => import('../pages/student/Dashboard.vue')
const StudentClasses = () => import('../pages/student/Classes.vue')
const StudentLiveClasses = () => import('../pages/student/LiveClasses.vue')
const StudentAssignments = () => import('../pages/student/Assignments.vue')
const StudentAssignmentAnswer = () => import('../pages/student/AssignmentAnswer.vue')
const StudentAssignmentResult = () => import('../pages/student/AssignmentResult.vue')
const StudentLibrary = () => import('../pages/student/Library.vue')
const StudentVideos = () => import('../pages/student/Videos.vue')
const StudentItemBank = () => import('../pages/student/ItemBank.vue')
const StudentChat = () => import('../pages/student/Chat.vue')
const StudentLearningMap = () => import('../pages/student/LearningMap.vue')
const StudentDownloads = () => import('../pages/student/Downloads.vue')
const StudentSettings = () => import('../pages/student/Settings.vue')
const StudentSearch = () => import('../pages/student/Search.vue')
const StudentAchievements = () => import('../pages/student/Achievements.vue')
const StudentAcademicHistory = () => import('../pages/student/AcademicHistory.vue')
const StudentVirtualLab = () => import('../pages/student/VirtualLab.vue')
const StudentVirtualLabExperiment = () => import('../pages/student/VirtualLabExperiment.vue')
const StudentVirtualLabPlayground = () => import('../pages/student/VirtualLabPlayground.vue')
const StudentConstructs = () => import('../pages/student/Constructs.vue')

// Teacher Pages
const TeacherDashboard = () => import('../pages/teacher/Dashboard.vue')
const TeacherChangePassword = () => import('../pages/teacher/ChangePassword.vue')
const TeacherLiveClasses = () => import('../pages/teacher/LiveClasses.vue')
const TeacherAssignments = () => import('../pages/teacher/Assignments.vue')
const AssignmentBuilder = () => import('../pages/teacher/AssignmentBuilder.vue')
const AssignmentSubmissions = () => import('../pages/teacher/AssignmentSubmissions.vue')
const MarkByQuestion = () => import('../pages/teacher/MarkByQuestion.vue')
const TeacherPlanner = () => import('../pages/teacher/Planner.vue')
const TermCopy = () => import('../pages/teacher/TermCopy.vue')
const TeacherLibrary = () => import('../pages/teacher/Library.vue')
const TeacherVideos = () => import('../pages/teacher/Videos.vue')
const TeacherItemBank = () => import('../pages/teacher/ItemBank.vue')
const TeacherChat = () => import('../pages/teacher/Chat.vue')
const TeacherSearch = () => import('../pages/teacher/Search.vue')
const TeacherEngagement = () => import('../pages/teacher/Engagement.vue')
const TeacherConstructs = () => import('../pages/teacher/Constructs.vue')
const TeacherCoverage = () => import('../pages/teacher/Coverage.vue')
const TeacherClassMap = () => import('../pages/teacher/ClassMap.vue')
const TeacherMarksheet = () => import('../pages/teacher/Marksheet.vue')
const TeacherPhysicalExams = () => import('../pages/teacher/PhysicalExams.vue')
const TeacherVirtualLab = () => import('../pages/teacher/VirtualLab.vue')
const TeacherSettings = () => import('../pages/teacher/Settings.vue')
const StudentPreview = () => import('../pages/teacher/StudentPreview.vue')
const ClassmatesPreview = () => import('../pages/teacher/preview/ClassmatesPreview.vue')
const LibraryPreview = () => import('../pages/teacher/preview/LibraryPreview.vue')
const ItemBankPreview = () => import('../pages/teacher/preview/ItemBankPreview.vue')
const LiveClassesPreview = () => import('../pages/teacher/preview/LiveClassesPreview.vue')
const VideosPreview = () => import('../pages/teacher/preview/VideosPreview.vue')
const ENotesPreview = () => import('../pages/teacher/preview/ENotesPreview.vue')
const VirtualLabPreview = () => import('../pages/teacher/preview/VirtualLabPreview.vue')
const ENotes = () => import('../pages/teacher/ENotes.vue')
const ENoteBuilder = () => import('../pages/teacher/ENoteBuilder.vue')
const ENotePreview = () => import('../pages/teacher/ENotePreview.vue')
const IctLab = () => import('../pages/common/IctLab.vue')
const IctLabActivity = () => import('../pages/common/IctLabActivity.vue')
const IctLabShowroom = () => import('../pages/common/IctLabShowroom.vue')
const IctLabRules = () => import('../pages/common/IctLabRules.vue')
const IctLabJourney = () => import('../pages/common/IctLabJourney.vue')
const IctLabHazards = () => import('../pages/common/IctLabHazards.vue')
const IctLabOnlineSafety = () => import('../pages/common/IctLabOnlineSafety.vue')
const IctLabBoot = () => import('../pages/common/IctLabBoot.vue')
const IctLabLaptopRepair = () => import('../pages/common/IctLabLaptopRepair.vue')
const AnatomyExplorer = () => import('../pages/common/AnatomyExplorer.vue')
const AnatomyModules = () => import('../pages/common/AnatomyModules.vue')
const AnatomyModule = () => import('../pages/common/AnatomyModule.vue')
const AnatomyBioDigital = () => import('../pages/common/AnatomyBioDigital.vue')
const AnatomySystem = () => import('../pages/common/AnatomySystem.vue')
const StudentENotes = () => import('../pages/student/ENotes.vue')

// HOD Pages
const HODDashboard = () => import('../pages/hod/Dashboard.vue')
const HODAnalytics = () => import('../pages/hod/Analytics.vue')
const HODTeachers = () => import('../pages/hod/Teachers.vue')
const HODStudents = () => import('../pages/hod/Students.vue')
const HODMarksheet = () => import('../pages/hod/Marksheet.vue')
const HODPhysicalExams = () => import('../pages/hod/PhysicalExams.vue')
// HODs and admins share the teacher's eLibrary shelves (the page adapts to the role)
const HODLibrary = () => import('../pages/teacher/Library.vue')
const HODENotes = () => import('../pages/hod/ENotes.vue')
// HODs and admins share the teacher's Videos and Item Bank pages (they adapt to the role)
const HODVideos = () => import('../pages/teacher/Videos.vue')
const HODItemBank = () => import('../pages/teacher/ItemBank.vue')
const HODAssessments = () => import('../pages/hod/Assessments.vue')
const HODAssignmentSubmissions = () => import('../pages/hod/AssignmentSubmissions.vue')
const HODCharts = () => import('../pages/hod/Charts.vue')
const HODLiveClasses = () => import('../pages/hod/LiveClasses.vue')
const HODSearch = () => import('../pages/hod/Search.vue')

// Admin Pages
const AdminDashboard = () => import('../pages/admin/Dashboard.vue')
const AdminUsers = () => import('../pages/admin/Admin.vue')
const AdminStudents = () => import('../pages/admin/Students.vue')
const AdminTeachers = () => import('../pages/admin/Teachers.vue')
const AdminAssignTeachers = () => import('../pages/admin/AssignTeachers.vue')
const AdminHODs = () => import('../pages/admin/HODs.vue')
const AdminDepartments = () => import('../pages/admin/Departments.vue')
const AdminSubjects = () => import('../pages/admin/Subjects.vue')
const AdminClasses = () => import('../pages/admin/Classes.vue')
const AdminAcademicYears = () => import('../pages/admin/AcademicYears.vue')
const AdminTerms = () => import('../pages/admin/Terms.vue')
const AdminENoteCurriculum = () => import('../pages/admin/ENoteCurriculum.vue')
const AdminConstructs = () => import('../pages/admin/Constructs.vue')
const AdminPromotion = () => import('../pages/admin/Promotion.vue')
const AdminDataChecks = () => import('../pages/admin/DataChecks.vue')
const AdminReports = () => import('../pages/admin/Reports.vue')
const AdminMarksheet = () => import('../pages/admin/Marksheet.vue')
const AdminPhysicalExams = () => import('../pages/admin/PhysicalExams.vue')
const AdminRewards = () => import('../pages/admin/Rewards.vue')
const AdminVirtualLab = () => import('../pages/admin/VirtualLab.vue')
const AdminDemoRequests = () => import('../pages/admin/DemoRequests.vue')
const AdminPrivacyReports = () => import('../pages/admin/PrivacyReports.vue')
const AdminFeedback = () => import('../pages/admin/Feedback.vue')
const AdminSettings = () => import('../pages/admin/Settings.vue')
const AdminLogs = () => import('../pages/admin/Logs.vue')
const AdminLibrary = () => import('../pages/teacher/Library.vue')
const AdminVideos = () => import('../pages/teacher/Videos.vue')
const AdminItemBank = () => import('../pages/teacher/ItemBank.vue')
const AdminNotes = () => import('../pages/admin/Notes.vue')
const AdminAssessments = () => import('../pages/admin/Assessments.vue')
const AdminCharts = () => import('../pages/admin/Charts.vue')
const AdminLiveClasses = () => import('../pages/admin/LiveClasses.vue')
const AdminChat = () => import('../pages/admin/Chat.vue')
const AdminSearch = () => import('../pages/admin/Search.vue')

const routes: RouteRecordRaw[] = [
  {
    path: '/',
    name: 'Landing',
    component: Landing
  },
  {
    // The privacy policy, and Report a concern - open to everyone, signed in or not
    path: '/privacy',
    name: 'Privacy',
    component: () => import('../pages/Privacy.vue')
  },
  {
    // Login slips to print - a class, or one student (teachers and admins; LoginSlipController)
    path: '/slips',
    name: 'LoginSlips',
    component: () => import('../pages/LoginSlips.vue'),
    meta: { requiresAuth: true, role: ['teacher', 'admin', 'super_admin'] }
  },
  {
    // Learners in no school ask to join (the team activates them in the developer portal)
    path: '/join',
    name: 'Join',
    component: () => import('../pages/Join.vue')
  },
  {
    // The developer portal - the Tusome team only, with its own login (DevPortalController)
    path: '/devportal',
    name: 'DevPortal',
    component: () => import('../pages/devportal/DevPortal.vue')
  },
  {
    // Anonymous feedback about Tusome - open to everyone, signed in or not
    path: '/feedback',
    name: 'Feedback',
    component: () => import('../pages/Feedback.vue')
  },
  {
    // The public user guide - open to everyone, signed in or not
    path: '/guide',
    name: 'Guide',
    component: Guide
  },
  {
    // "Who it's for" pages - /for/schools, /for/teachers, /for/students (data/audiences.ts)
    path: '/for/:who',
    name: 'ForAudience',
    component: () => import('../pages/ForAudience.vue')
  },
  {
    // A school's private demo link (sent from Admin > Demo requests) - the doors into the demo school
    path: '/demo/:token',
    name: 'DemoAccess',
    component: () => import('../pages/DemoAccess.vue')
  },
  {
    // A parent's private weekly update on their child - opened from the school's link, no login
    path: '/parent/:token',
    name: 'ParentView',
    component: () => import('../pages/ParentView.vue')
  },
  {
    path: '/login',
    name: 'Login',
    component: Login
  },
  {
    // Signs out and shows the sign-in page. Student Voice sends learners here when they finish
    // voting, so the next learner on a shared computer signs in with their own account.
    path: '/signout',
    name: 'SignOut',
    component: Login,
    beforeEnter: async () => {
      await useAuthStore().logout()
      return { path: '/login' }
    }
  },
  // Accounts come from the school and passwords are reset by it, so these old addresses lead to
  // the page that really helps
  { path: '/register', redirect: '/join' },
  { path: '/forgot-password', redirect: { path: '/login', query: { help: 'password' } } },
  { path: '/reset-password', redirect: { path: '/login', query: { help: 'password' } } },
  {
    path: '/student',
    component: MainLayout,
    meta: { requiresAuth: true, role: 'student' },
    children: [
      { path: '', redirect: '/student/dashboard' },
      { path: 'revision', name: 'StudentRevision', component: () => import('../pages/student/Revision.vue') },
      { path: 'exam-plan', name: 'StudentExamPlan', component: () => import('../pages/student/ExamPlan.vue') },
      { path: 'helpers', name: 'StudentHelpers', component: () => import('../pages/student/Helpers.vue') },
      { path: 'itembank/:id/timed', name: 'StudentPaperTimed', component: () => import('../pages/student/PaperTimed.vue') },
      { path: 'mistakes', name: 'StudentMistakes', component: () => import('../pages/student/Mistakes.vue') },
      { path: 'challenge', name: 'StudentChallenge', component: () => import('../pages/student/Challenge.vue') },
      { path: 'made-by-us', name: 'StudentMadeByUs', component: () => import('../pages/student/MadeByUs.vue') },
      { path: 'listen', name: 'StudentListen', component: () => import('../pages/student/Listen.vue') },
      { path: 'dashboard', name: 'StudentDashboard', component: StudentDashboard },
      { path: 'classes', name: 'StudentClasses', component: StudentClasses },
      { path: 'live-classes', name: 'StudentLiveClasses', component: StudentLiveClasses },
      { path: 'assignments', name: 'StudentAssignments', component: StudentAssignments },
      { path: 'assignments/:id/answer', name: 'StudentAssignmentAnswer', component: StudentAssignmentAnswer },
      { path: 'assignments/:id/submission/:submissionId', name: 'StudentAssignmentSubmission', component: StudentAssignmentResult, meta: { viewMode: 'submission' } },
      { path: 'assignments/:id/result/:submissionId', name: 'StudentAssignmentResult', component: StudentAssignmentResult, meta: { viewMode: 'result' } },
      { path: 'library', name: 'StudentLibrary', component: StudentLibrary },
      { path: 'publications', name: 'StudentPublications', component: () => import('../pages/student/Publications.vue') },
      { path: 'videos', name: 'StudentVideos', component: StudentVideos },
      { path: 'notes', redirect: '/student/enotes' },
      { path: 'enotes', name: 'StudentENotes', component: StudentENotes },
      { path: 'enotes/:id', name: 'StudentENoteTopic', component: ENotePreview, meta: { studentMode: true, immersiveReader: true } },
      { path: 'itembank', name: 'StudentItemBank', component: StudentItemBank },
      { path: 'itembank/:id/paper', name: 'StudentPaperReader', component: () => import('../pages/student/PaperReader.vue') },
      { path: 'chat', name: 'StudentChat', component: StudentChat, meta: { fullScreenChat: true } },
      // Tusome AI (separate service) inside Tusome: pages/TusomeAi.vue
      { path: 'ai', name: 'StudentTusomeAi', component: () => import('../pages/TusomeAi.vue') },
      { path: 'reports', redirect: '/student/dashboard' },
      { path: 'learning-map', name: 'StudentLearningMap', component: StudentLearningMap },
      { path: 'ask', name: 'StudentAskNotes', component: () => import('../pages/student/AskNotes.vue') },
      { path: 'my-path', name: 'StudentMyPath', component: () => import('../pages/student/MyPath.vue') },
      { path: 'study-groups', name: 'StudentStudyGroups', component: () => import('../pages/student/StudyGroups.vue') },
      { path: 'notices', name: 'StudentNotices', component: () => import('../pages/common/Noticeboard.vue') },
      { path: 'my-notes', name: 'StudentMyNotes', component: () => import('../pages/student/MyNotes.vue') },
      { path: 'downloads', name: 'StudentDownloads', component: StudentDownloads },
      { path: 'settings', name: 'StudentSettings', component: StudentSettings },
      { path: 'search', name: 'StudentSearch', component: StudentSearch },
      { path: 'achievements', name: 'StudentAchievements', component: StudentAchievements },
      { path: 'report-card', name: 'StudentReportCard', component: () => import('../pages/student/ReportCardPage.vue') },
      { path: 'academic-history', name: 'StudentAcademicHistory', component: StudentAcademicHistory },
      { path: 'virtual-lab', name: 'StudentVirtualLab', component: StudentVirtualLab },
      { path: 'ict-lab', name: 'StudentIctLab', component: IctLab },
      { path: 'anatomy', name: 'StudentAnatomy', component: AnatomyExplorer },
      { path: 'anatomy/modules', name: 'StudentAnatomyModules', component: AnatomyModules },
      { path: 'anatomy/modules/:id', name: 'StudentAnatomyModule', component: AnatomyModule },
      { path: 'anatomy/biodigital', name: 'StudentAnatomyBioDigital', component: AnatomyBioDigital },
      { path: 'anatomy/systems/:key', name: 'StudentAnatomySystem', component: AnatomySystem },
      { path: 'ict-lab/showroom', name: 'StudentIctLabShowroom', component: IctLabShowroom },
      { path: 'ict-lab/rules', name: 'StudentIctLabRules', component: IctLabRules },
      { path: 'ict-lab/journey', name: 'StudentIctLabJourney', component: IctLabJourney },
      { path: 'ict-lab/hazards', name: 'StudentIctLabHazards', component: IctLabHazards },
      { path: 'ict-lab/online-safety', name: 'StudentIctLabOnlineSafety', component: IctLabOnlineSafety },
      { path: 'ict-lab/boot', name: 'StudentIctLabBoot', component: IctLabBoot },
      { path: 'ict-lab/laptop-repair', name: 'StudentIctLabLaptopRepair', component: IctLabLaptopRepair },
      { path: 'ict-lab/:activity', name: 'StudentIctLabActivity', component: IctLabActivity },
      { path: 'virtual-lab/playground', name: 'StudentVirtualLabPlayground', component: StudentVirtualLabPlayground },
      { path: 'constructs', name: 'StudentConstructs', component: StudentConstructs },
      // an experiment linked on an eNote page that was not set for the class: practice, nothing saved
      { path: 'virtual-lab/practice/:experimentId', name: 'StudentVirtualLabPractice', component: StudentVirtualLabExperiment, meta: { practice: true, practiceRole: 'student' } },
      { path: 'virtual-lab/:assignmentId', name: 'StudentVirtualLabExperiment', component: StudentVirtualLabExperiment }
    ]
  },
  {
    // Standalone (renders its own plain-white page, not the MainLayout sidebar) -
    // deliberately outside the /teacher route record below so it's never itself subject to the
    // must-change-password redirect it exists to satisfy. A teacher on a temporary password can
    // only reach this page and logout - see the router guard's mustChangePassword check.
    path: '/teacher/change-password',
    name: 'TeacherChangePassword',
    component: TeacherChangePassword,
    meta: { requiresAuth: true, role: 'teacher' }
  },
  {
    path: '/teacher',
    component: MainLayout,
    meta: { requiresAuth: true, role: 'teacher' },
    children: [
      { path: '', redirect: '/teacher/dashboard' },
      { path: 'dashboard', name: 'TeacherDashboard', component: TeacherDashboard },
      { path: 'classes', name: 'TeacherClasses', component: () => import('../pages/teacher/Classes.vue') },
      // the old page of one stream: its learners are on My Classes now
      { path: 'classes/:id', redirect: '/teacher/classes' },
      { path: 'live-classes', name: 'TeacherLiveClasses', component: TeacherLiveClasses },
      { path: 'assignments', name: 'TeacherAssignments', component: TeacherAssignments },
      { path: 'assignments/create', name: 'AssignmentBuilder', component: AssignmentBuilder },
      { path: 'assignments/:id', name: 'AssignmentView', component: AssignmentBuilder },
      { path: 'assignments/:id/edit', name: 'AssignmentEdit', component: AssignmentBuilder },
      { path: 'assignments/:id/submissions', name: 'AssignmentSubmissions', component: AssignmentSubmissions },
      { path: 'assignments/:id/mark-by-question', name: 'MarkByQuestion', component: MarkByQuestion },
      { path: 'planner', name: 'TeacherPlanner', component: TeacherPlanner },
      { path: 'itembank/papers/:id', name: 'PaperBuilder', component: () => import('../pages/teacher/PaperBuilder.vue') },
      { path: 'itembank/:id/paper', name: 'TeacherPaperReader', component: () => import('../pages/student/PaperReader.vue'), meta: { previewRole: 'teacher' } },
      { path: 'term-copy', name: 'TermCopy', component: TermCopy },
      { path: 'assignments/:id/preview', name: 'TeacherAssignmentPreview', component: StudentAssignmentAnswer, meta: { previewRole: 'teacher' } },
      {
        // Nested (not flat siblings) so the module content renders inside StudentPreview's own
        // <router-view>, keeping the class/stream/module picker mounted and visible above it -
        // switching modules no longer feels like leaving the page.
        path: 'preview',
        name: 'StudentPreview',
        component: StudentPreview,
        children: [
          { path: 'classes/:classId', name: 'ClassmatesPreview', component: ClassmatesPreview },
          { path: 'library/:classId', name: 'LibraryPreview', component: LibraryPreview },
          { path: 'itembank/:classId', name: 'ItemBankPreview', component: ItemBankPreview },
          { path: 'live-classes/:classId', name: 'LiveClassesPreview', component: LiveClassesPreview },
          { path: 'videos/:classId', name: 'VideosPreview', component: VideosPreview },
          { path: 'enotes/:classId', name: 'ENotesPreview', component: ENotesPreview },
          { path: 'enotes/:classId/topics/:id', name: 'ENotesTopicPreview', component: ENotePreview, meta: { previewRole: 'teacher', immersiveReader: true } },
          { path: 'virtual-lab/:classId', name: 'VirtualLabPreview', component: VirtualLabPreview },
        ]
      },
      { path: 'library', name: 'TeacherLibrary', component: TeacherLibrary },
      { path: 'publications', name: 'TeacherPublications', component: () => import('../pages/teacher/Publications.vue') },
      { path: 'videos', name: 'TeacherVideos', component: TeacherVideos },
      { path: 'notes', redirect: '/teacher/enotes' },
      { path: 'itembank', name: 'TeacherItemBank', component: TeacherItemBank },
      { path: 'chat', name: 'TeacherChat', component: TeacherChat, meta: { fullScreenChat: true } },
      // a class teacher reads their own stream's chats: the admin's monitor page, limited to that stream
      { path: 'stream-chats', name: 'TeacherStreamChats', component: AdminChat, meta: { fullScreenChat: true, streamChats: true } },
      // Tusome AI (separate service) inside Tusome: pages/TusomeAi.vue
      { path: 'ai', name: 'TeacherTusomeAi', component: () => import('../pages/TusomeAi.vue') },
      { path: 'reports', redirect: '/teacher/dashboard' },
      { path: 'engagement', name: 'TeacherEngagement', component: TeacherEngagement },
      { path: 'constructs', name: 'TeacherConstructs', component: TeacherConstructs },
      { path: 'coverage', name: 'TeacherCoverage', component: TeacherCoverage },
      { path: 'class-map', name: 'TeacherClassMap', component: TeacherClassMap },
      { path: 'live-quiz', name: 'TeacherLiveQuiz', component: () => import('../pages/teacher/LiveQuiz.vue') },
      { path: 'live-quiz/:id', name: 'TeacherLiveQuizHost', component: () => import('../pages/teacher/LiveQuizHost.vue') },
      { path: 'teach-next', name: 'TeacherTeachNext', component: () => import('../pages/teacher/TeachNext.vue') },
      { path: 'made-by-us', name: 'TeacherMadeByUs', component: () => import('../pages/teacher/MadeByUs.vue') },
      { path: 'early-warning', name: 'TeacherEarlyWarning', component: () => import('../pages/teacher/EarlyWarning.vue') },
      { path: 'report-cards', name: 'TeacherReportCards', component: () => import('../pages/teacher/ReportCards.vue') },
      { path: 'cases', name: 'TeacherCases', component: () => import('../pages/teacher/Cases.vue') },
      { path: 'notices', name: 'TeacherNotices', component: () => import('../pages/common/Noticeboard.vue') },
      { path: 'scheme', name: 'TeacherScheme', component: () => import('../pages/teacher/Scheme.vue') },
      { path: 'enote-questions', name: 'TeacherENoteQuestions', component: () => import('../pages/teacher/ENoteQuestions.vue') },
      { path: 'settings', name: 'TeacherSettings', component: TeacherSettings },
      { path: 'enotes', name: 'ENotes', component: ENotes },
      { path: 'enotes/builder/:id', name: 'ENoteBuilder', component: ENoteBuilder },
      { path: 'enotes/:id/explanations', name: 'ENoteExplanations', component: () => import('../pages/teacher/ENoteExplanations.vue') },
      { path: 'enotes/preview/:id', name: 'ENotePreview', component: ENotePreview, meta: { immersiveReader: true } },
      { path: 'search', name: 'TeacherSearch', component: TeacherSearch },
      { path: 'marksheet', name: 'TeacherMarksheet', component: TeacherMarksheet },
      { path: 'physical-exams', name: 'TeacherPhysicalExams', component: TeacherPhysicalExams },
      { path: 'virtual-lab', name: 'TeacherVirtualLab', component: TeacherVirtualLab },
      { path: 'simulations', name: 'TeacherSimulationStudio', component: () => import('../pages/teacher/SimulationStudio.vue') },
      { path: 'simulations/:id', name: 'TeacherSimulationEditor', component: () => import('../pages/teacher/SimulationEditor.vue') },
      { path: 'ict-lab', name: 'TeacherIctLab', component: IctLab },
      { path: 'anatomy', name: 'TeacherAnatomy', component: AnatomyExplorer },
      { path: 'anatomy/modules', name: 'TeacherAnatomyModules', component: AnatomyModules },
      { path: 'anatomy/modules/:id', name: 'TeacherAnatomyModule', component: AnatomyModule },
      { path: 'anatomy/biodigital', name: 'TeacherAnatomyBioDigital', component: AnatomyBioDigital },
      { path: 'anatomy/systems/:key', name: 'TeacherAnatomySystem', component: AnatomySystem },
      { path: 'ict-lab/showroom', name: 'TeacherIctLabShowroom', component: IctLabShowroom },
      { path: 'ict-lab/rules', name: 'TeacherIctLabRules', component: IctLabRules },
      { path: 'ict-lab/journey', name: 'TeacherIctLabJourney', component: IctLabJourney },
      { path: 'ict-lab/hazards', name: 'TeacherIctLabHazards', component: IctLabHazards },
      { path: 'ict-lab/online-safety', name: 'TeacherIctLabOnlineSafety', component: IctLabOnlineSafety },
      { path: 'ict-lab/boot', name: 'TeacherIctLabBoot', component: IctLabBoot },
      { path: 'ict-lab/laptop-repair', name: 'TeacherIctLabLaptopRepair', component: IctLabLaptopRepair },
      { path: 'ict-lab/results', name: 'TeacherIctLabResults', component: () => import('../pages/common/IctLabResults.vue') },
      { path: 'ict-lab/:activity', name: 'TeacherIctLabActivity', component: IctLabActivity },
      { path: 'virtual-lab/playground', name: 'TeacherVirtualLabPlayground', component: StudentVirtualLabPlayground },
      // A teacher doing an experiment exactly like a student (same page; nothing saved, no submit)
      { path: 'virtual-lab/practice/:experimentId', name: 'TeacherVirtualLabPractice', component: StudentVirtualLabExperiment, meta: { practice: true, practiceRole: 'teacher' } }
    ]
  },
  {
    path: '/hod',
    component: MainLayout,
    meta: { requiresAuth: true, role: 'hod' },
    children: [
      { path: '', redirect: '/hod/dashboard' },
      { path: 'dashboard', name: 'HODDashboard', component: HODDashboard },
      { path: 'analytics', name: 'HODAnalytics', component: HODAnalytics },
      { path: 'teachers', name: 'HODTeachers', component: HODTeachers },
      { path: 'students', name: 'HODStudents', component: HODStudents },
      { path: 'subjects', redirect: '/hod/dashboard' },
      { path: 'reports', redirect: '/hod/dashboard' },
      { path: 'term-report', name: 'HODTermReport', component: () => import('../pages/hod/TermReport.vue') },
      { path: 'report-cards', name: 'HODReportCards', component: () => import('../pages/teacher/ReportCards.vue') },
      { path: 'approvals', redirect: '/hod/dashboard' },
      { path: 'library', name: 'HODLibrary', component: HODLibrary },
      { path: 'enotes', name: 'HODENotes', component: HODENotes },
      { path: 'enotes/:id', name: 'HODENoteTopic', component: ENotePreview, meta: { previewRole: 'hod', immersiveReader: true } },
      { path: 'videos', name: 'HODVideos', component: HODVideos },
      { path: 'itembank', name: 'HODItemBank', component: HODItemBank },
      // The admin's Virtual Lab page, limited to the HOD's department (meta.labRole)
      { path: 'virtual-lab', name: 'HODVirtualLab', component: AdminVirtualLab, meta: { labRole: 'hod' } },
      { path: 'ict-lab', name: 'HODIctLab', component: IctLab },
      { path: 'anatomy', name: 'HODAnatomy', component: AnatomyExplorer },
      { path: 'anatomy/modules', name: 'HODAnatomyModules', component: AnatomyModules },
      { path: 'anatomy/modules/:id', name: 'HODAnatomyModule', component: AnatomyModule },
      { path: 'anatomy/biodigital', name: 'HODAnatomyBioDigital', component: AnatomyBioDigital },
      { path: 'anatomy/systems/:key', name: 'HODAnatomySystem', component: AnatomySystem },
      { path: 'ict-lab/showroom', name: 'HODIctLabShowroom', component: IctLabShowroom },
      { path: 'ict-lab/rules', name: 'HODIctLabRules', component: IctLabRules },
      { path: 'ict-lab/journey', name: 'HODIctLabJourney', component: IctLabJourney },
      { path: 'ict-lab/hazards', name: 'HODIctLabHazards', component: IctLabHazards },
      { path: 'ict-lab/online-safety', name: 'HODIctLabOnlineSafety', component: IctLabOnlineSafety },
      { path: 'ict-lab/boot', name: 'HODIctLabBoot', component: IctLabBoot },
      { path: 'ict-lab/laptop-repair', name: 'HODIctLabLaptopRepair', component: IctLabLaptopRepair },
      { path: 'ict-lab/results', name: 'HODIctLabResults', component: () => import('../pages/common/IctLabResults.vue') },
      { path: 'ict-lab/:activity', name: 'HODIctLabActivity', component: IctLabActivity },
      { path: 'virtual-lab/practice/:experimentId', name: 'HODVirtualLabPractice', component: StudentVirtualLabExperiment, meta: { practice: true, practiceRole: 'hod' } },
      // the department's students' work on one experiment, view only
      { path: 'virtual-lab/experiments/:experimentId/student-work', name: 'HODVirtualLabStudentWork', component: () => import('../pages/admin/VirtualLabStudentWork.vue'), meta: { labRole: 'hod' } },
      { path: 'assessments', name: 'HODAssessments', component: HODAssessments },
      { path: 'marking', name: 'HODMarking', component: () => import('../pages/hod/Marking.vue') },
      { path: 'assessments/:id/preview', name: 'HODAssignmentPreview', component: StudentAssignmentAnswer, meta: { previewRole: 'hod' } },
      { path: 'assessments/:id/submissions', name: 'HODAssignmentSubmissions', component: HODAssignmentSubmissions },
      { path: 'assessments/:id/submissions/:submissionId', name: 'HODSubmissionDetail', component: StudentAssignmentResult, meta: { previewRole: 'hod' } },
      { path: 'charts', name: 'HODCharts', component: HODCharts },
      { path: 'live-classes', name: 'HODLiveClasses', component: HODLiveClasses },
      { path: 'chat', name: 'HODChat', component: TeacherChat, meta: { fullScreenChat: true } },
      // Tusome AI (separate service) inside Tusome: pages/TusomeAi.vue
      { path: 'ai', name: 'HODTusomeAi', component: () => import('../pages/TusomeAi.vue') },
      { path: 'early-warning', name: 'HODEarlyWarning', component: () => import('../pages/teacher/EarlyWarning.vue') },
      { path: 'cases', name: 'HODCases', component: () => import('../pages/teacher/Cases.vue') },
      { path: 'case-records', name: 'HODCaseRecords', component: () => import('../pages/common/CaseRecords.vue') },
      { path: 'notices', name: 'HODNotices', component: () => import('../pages/common/Noticeboard.vue') },
      { path: 'marksheet', name: 'HODMarksheet', component: HODMarksheet },
      { path: 'physical-exams', name: 'HODPhysicalExams', component: HODPhysicalExams },
      { path: 'search', name: 'HODSearch', component: HODSearch }
    ]
  },
  {
    path: '/admin',
    component: MainLayout,
    meta: { requiresAuth: true, role: ['admin', 'super_admin'] },
    children: [
      { path: '', redirect: '/admin/dashboard' },
      { path: 'dashboard', name: 'AdminDashboard', component: AdminDashboard },
      { path: 'student-sign-ins', name: 'AdminStudentSignIns', component: () => import('../pages/admin/StudentSignIns.vue') },
      { path: 'users', name: 'AdminUsers', component: AdminUsers },
      { path: 'students', name: 'AdminStudents', component: AdminStudents },
      { path: 'bulk-enrol', name: 'AdminBulkEnrol', component: () => import('../pages/admin/BulkEnrol.vue') },
      { path: 'teachers', name: 'AdminTeachers', component: AdminTeachers },
      { path: 'assign-teachers', name: 'AdminAssignTeachers', component: AdminAssignTeachers },
      { path: 'hods', name: 'AdminHODs', component: AdminHODs },
      { path: 'departments', name: 'AdminDepartments', component: AdminDepartments },
      { path: 'subjects', name: 'AdminSubjects', component: AdminSubjects },
      { path: 'classes', name: 'AdminClasses', component: AdminClasses },
      { path: 'academic-years', name: 'AdminAcademicYears', component: AdminAcademicYears },
      { path: 'terms', name: 'AdminTerms', component: AdminTerms },
      { path: 'enotes-curriculum', name: 'AdminENoteCurriculum', component: AdminENoteCurriculum },
      { path: 'constructs', name: 'AdminConstructs', component: AdminConstructs },
      { path: 'promotion', name: 'AdminPromotion', component: AdminPromotion },
      { path: 'checks', name: 'AdminDataChecks', component: AdminDataChecks },
      { path: 'reports', name: 'AdminReports', component: AdminReports },
      { path: 'audit-logs', redirect: '/admin/logs' },
      { path: 'demo-requests', name: 'AdminDemoRequests', component: AdminDemoRequests },
      { path: 'voice-calls', name: 'AdminVoiceCalls', component: () => import('../pages/admin/VoiceCalls.vue') },
      { path: 'privacy-reports', name: 'AdminPrivacyReports', component: AdminPrivacyReports },
      { path: 'feedback', name: 'AdminFeedback', component: AdminFeedback },
      { path: 'parent-links', name: 'AdminParentLinks', component: () => import('../pages/admin/ParentLinks.vue'), meta: { role: ['super_admin'] } },
      { path: 'cases', name: 'AdminCases', component: () => import('../pages/common/CaseRecords.vue') },
      { path: 'cases/new', name: 'AdminRecordCase', component: () => import('../pages/teacher/Cases.vue') },
      { path: 'notices', name: 'AdminNotices', component: () => import('../pages/common/Noticeboard.vue') },
      { path: 'exam-dates', name: 'AdminExamDates', component: () => import('../pages/admin/ExamDates.vue') },
      { path: 'permissions', redirect: '/admin/dashboard' },
      { path: 'settings', name: 'AdminSettings', component: AdminSettings },
      { path: 'backup', redirect: '/admin/dashboard' },
      { path: 'logs', name: 'AdminLogs', component: AdminLogs },
      { path: 'logs/report', name: 'AdminUsageReport', component: () => import('../pages/admin/UsageReport.vue') },
      { path: 'impact', name: 'AdminImpactReport', component: () => import('../pages/admin/ImpactReport.vue') },
      // what each teacher did on a day or over days, ranked, as a PDF (from the dashboard)
      { path: 'module-use', name: 'AdminModuleUse', component: () => import('../pages/admin/ModuleUse.vue') },
      { path: 'teacher-activity-report', name: 'AdminTeacherActivityReport', component: () => import('../pages/admin/TeacherActivityReport.vue') },
      { path: 'library', name: 'AdminLibrary', component: AdminLibrary },
      { path: 'videos', name: 'AdminVideos', component: AdminVideos },
      { path: 'itembank', name: 'AdminItemBank', component: AdminItemBank },
      { path: 'notes', name: 'AdminNotes', component: AdminNotes },
      // the same book reader students, teachers and HODs read in (read-only oversight)
      { path: 'notes/:id', name: 'AdminNoteTopic', component: ENotePreview, meta: { previewRole: 'admin', immersiveReader: true } },
      { path: 'assessments', name: 'AdminAssessments', component: AdminAssessments },
      { path: 'supervision', name: 'AdminSupervision', component: () => import('../pages/admin/Supervision.vue') },
      { path: 'supervision/report', name: 'AdminTeacherReport', component: () => import('../pages/admin/TeacherReport.vue') },
      { path: 'end-of-term', name: 'AdminEndOfTerm', component: () => import('../pages/admin/EndOfTerm.vue') },
      { path: 'assessments/:id/preview', name: 'AdminAssignmentPreview', component: StudentAssignmentAnswer, meta: { previewRole: 'admin' } },
      { path: 'assessments/:id/submissions', name: 'AdminAssignmentSubmissions', component: HODAssignmentSubmissions, meta: { staffRole: 'admin' } },
      { path: 'assessments/:id/submissions/:submissionId', name: 'AdminSubmissionDetail', component: StudentAssignmentResult, meta: { previewRole: 'admin' } },
      { path: 'charts', name: 'AdminCharts', component: AdminCharts },
      { path: 'live-classes', name: 'AdminLiveClasses', component: AdminLiveClasses },
      { path: 'chat', name: 'AdminChat', component: AdminChat, meta: { fullScreenChat: true } },
      // Tusome AI (separate service) inside Tusome: pages/TusomeAi.vue
      { path: 'ai', name: 'AdminTusomeAi', component: () => import('../pages/TusomeAi.vue') },
      // the super admin's own messages (students and teachers write to them) - the chat page teachers use
      { path: 'messages', name: 'AdminMessages', component: TeacherChat, meta: { fullScreenChat: true } },
      { path: 'marksheet', name: 'AdminMarksheet', component: AdminMarksheet },
      { path: 'physical-exams', name: 'AdminPhysicalExams', component: AdminPhysicalExams },
      { path: 'rewards', name: 'AdminRewards', component: AdminRewards },
      { path: 'virtual-lab', name: 'AdminVirtualLab', component: AdminVirtualLab },
      { path: 'simulations', name: 'AdminSimulations', component: () => import('../pages/admin/Simulations.vue') },
      { path: 'simulations/:id', name: 'AdminSimulationEditor', component: () => import('../pages/teacher/SimulationEditor.vue') },
      { path: 'ict-lab', name: 'AdminIctLab', component: IctLab },
      { path: 'anatomy', name: 'AdminAnatomy', component: AnatomyExplorer },
      { path: 'anatomy/modules', name: 'AdminAnatomyModules', component: AnatomyModules },
      { path: 'anatomy/modules/:id', name: 'AdminAnatomyModule', component: AnatomyModule },
      { path: 'anatomy/biodigital', name: 'AdminAnatomyBioDigital', component: AnatomyBioDigital },
      { path: 'anatomy/systems/:key', name: 'AdminAnatomySystem', component: AnatomySystem },
      { path: 'ict-lab/showroom', name: 'AdminIctLabShowroom', component: IctLabShowroom },
      { path: 'ict-lab/rules', name: 'AdminIctLabRules', component: IctLabRules },
      { path: 'ict-lab/journey', name: 'AdminIctLabJourney', component: IctLabJourney },
      { path: 'ict-lab/hazards', name: 'AdminIctLabHazards', component: IctLabHazards },
      { path: 'ict-lab/online-safety', name: 'AdminIctLabOnlineSafety', component: IctLabOnlineSafety },
      { path: 'ict-lab/boot', name: 'AdminIctLabBoot', component: IctLabBoot },
      { path: 'ict-lab/laptop-repair', name: 'AdminIctLabLaptopRepair', component: IctLabLaptopRepair },
      { path: 'ict-lab/:activity', name: 'AdminIctLabActivity', component: IctLabActivity },
      // An admin opening an experiment to view its diagram/procedure - same page as the teacher
      // practice route, nothing saved, no submit.
      { path: 'virtual-lab/practice/:experimentId', name: 'AdminVirtualLabPractice', component: StudentVirtualLabExperiment, meta: { practice: true, practiceRole: 'admin' } },
      // every student's work on one experiment, view only
      { path: 'virtual-lab/experiments/:experimentId/student-work', name: 'AdminVirtualLabStudentWork', component: () => import('../pages/admin/VirtualLabStudentWork.vue') },
      { path: 'search', name: 'AdminSearch', component: AdminSearch }
    ]
  },
  {
    path: '/:pathMatch(.*)*',
    redirect: '/login'
  }
]

const router = createRouter({
  // BASE_URL is '/' in both dev and the production build (see vite.config.ts's `base`).
  history: createWebHistory(import.meta.env.BASE_URL),
  routes,
  // Only the public pages scroll here: a #section link (/#demo, /guide#teacher) goes to it, and
  // moving between the website and the guide starts at the top. Everything else is left alone,
  // so in-app pages that update their own query string keep their place.
  scrollBehavior(to, from, savedPosition) {
    const isPublic = (path: string) => path === '/' || path === '/guide' || path === '/privacy' || path === '/feedback' || path === '/join' || path.startsWith('/for/')
    if (!isPublic(to.path)) return false
    if (savedPosition) return savedPosition
    if (to.hash) return { el: to.hash, top: 80, behavior: to.path === from.path ? 'smooth' : 'auto' }
    if (to.path !== from.path) return { top: 0 }
    return false
  }
})

// Navigation guard
router.beforeEach((to, from, next) => {
  const authStore = useAuthStore()
  
  // If store is empty but isAuthenticated is true, reset it (inconsistent state after logout)
  if (!authStore.user && authStore.isAuthenticated) {
    authStore.isAuthenticated = false
  }
  
  // If store is empty and not authenticated, try to load from localStorage. Goes through the
  // store's own restoreFromStorage() (not an inline parse) so dual-role state - activeRole/
  // secondaryRole/teacherId, for a HOD assigned from an existing teacher account - is re-derived
  // exactly like login() does, instead of a hard refresh silently dropping the role switcher.
  if (!authStore.user && !authStore.isAuthenticated) {
    authStore.restoreFromStorage()
  }
  
  
  // Check if route requires authentication
  if (to.meta.requiresAuth) {
    if (!authStore.isAuthenticated) {
      next('/login')
      return
    }
    
    // Check role requirements
    if (to.meta.role) {
      const requiredRole = to.meta.role
      const hasRequiredRole = Array.isArray(requiredRole) 
        ? authStore.hasAnyRole(requiredRole as string[])
        : authStore.hasRole(requiredRole as string)
      
      
      if (!hasRequiredRole) {
        // Redirect to appropriate dashboard based on user role
        const role = authStore.userRole
        if (role === 'student') next('/student/dashboard')
        else if (role === 'teacher') next('/teacher/dashboard')
        else if (role === 'hod') next('/hod/dashboard')
        else if (role === 'admin' || role === 'super_admin') next('/admin/dashboard')
        else next('/login')
        return
      }
    }
  }
  
  // A teacher still on a temporary/admin-set password can only reach the change-password page
  // (and logout, which just flips isAuthenticated to false and lands on /login, bypassing this
  // check entirely) - see MustChangePasswordMiddleware for the matching backend enforcement.
  // Re-entrant: if the role check above already redirected elsewhere (e.g. away from a /hod
  // route back to /teacher/dashboard), that next() call re-triggers this guard on the new
  // target, so this still catches it.
  if (
    authStore.isAuthenticated &&
    authStore.userRole === 'teacher' &&
    (authStore.user as any)?.must_change_password &&
    to.name !== 'TeacherChangePassword'
  ) {
    next('/teacher/change-password')
    return
  }

  // A signed-in user may still go back to the website from the guide, the privacy page or a /for/* page (its
  // "Tusome home" links); opening the site fresh still takes them to their dashboard.
  const fromPublicPage = from.matched.length > 0 && (from.path === '/guide' || from.path === '/privacy' || from.path === '/feedback' || from.path.startsWith('/for/'))
  if (authStore.isAuthenticated && to.path === '/' && fromPublicPage) {
    next()
    return
  }

  // If authenticated and trying to access the landing/auth pages, redirect to dashboard
  if (authStore.isAuthenticated && (to.path === '/' || to.path === '/login')) {
    const role = authStore.userRole
    if (role === 'student') next('/student/dashboard')
    else if (role === 'teacher') next('/teacher/dashboard')
    else if (role === 'hod') next('/hod/dashboard')
    else if (role === 'admin' || role === 'super_admin') next('/admin/dashboard')
    else next('/login')
    return
  }
  
  next()
})

export default router
