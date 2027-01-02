<?php

declare(strict_types=1);

namespace eSpace\Routes;

use eSpace\Routes\Router;

/**
 * API Routes
 * 
 * Defines all API endpoints for the eSpace application.
 * Routes are organized by module and include middleware for authentication and authorization.
 */

// Load routes
require_once __DIR__ . '/Router.php';

// Public routes (no authentication required)
Router::post('/api/auth/login', 'eSpace\App\Controllers\AuthController@login');
Router::get('/api/login-slides', 'eSpace\App\Controllers\DevPortalController@publicLoginSlides');
// No public /auth/register (it took the role from the request) and no emailed password reset (it
// handed the token back to whoever asked): admins create accounts and reset passwords.

// A school asking for a demo, from the public landing page
Router::post('/api/demo-requests', 'eSpace\App\Controllers\DemoRequestController@store');
// The live demo school: one tap in as a learner, teacher, head teacher or parent (DemoController)
Router::get('/api/demo/link/{token}', 'eSpace\App\Controllers\DemoController@link');
Router::post('/api/demo/enter', 'eSpace\App\Controllers\DemoController@enter');
// A privacy or safety concern, from the public Privacy page (signed in or not)
Router::post('/api/privacy-reports', 'eSpace\App\Controllers\PrivacyReportController@store');
// "Message the super admin" on the login page, for someone who can't sign in
Router::post('/api/login-help', 'eSpace\App\Controllers\LoginHelpController@store');
// Anonymous feedback about Tusome, from /feedback (signed in or not)
Router::get('/api/feedback/form', 'eSpace\App\Controllers\FeedbackController@form');
Router::post('/api/feedback', 'eSpace\App\Controllers\FeedbackController@store');
// An independent learner (in no school) asking to join, from /join
Router::post('/api/learner-requests', 'eSpace\App\Controllers\LearnerRequestController@store');
// The developer portal (tusome.ug/devportal) - the Tusome team only; its own login, checked in
// the controller, apart from every school's accounts
Router::post('/api/devportal/login', 'eSpace\App\Controllers\DevPortalController@login');
Router::post('/api/devportal/logout', 'eSpace\App\Controllers\DevPortalController@logout');
Router::get('/api/devportal/me', 'eSpace\App\Controllers\DevPortalController@me');
// Tusome AI's AI Dashboard (library, training, models), for the team only
Router::get('/api/devportal/tusome-ai', 'eSpace\App\Controllers\DevPortalController@tusomeAi');
Router::get('/api/devportal/schools', 'eSpace\App\Controllers\DevPortalController@schools');
Router::post('/api/devportal/schools', 'eSpace\App\Controllers\DevPortalController@createSchool');
Router::put('/api/devportal/schools/{id}', 'eSpace\App\Controllers\DevPortalController@updateSchool');
Router::post('/api/devportal/schools/{id}/content', 'eSpace\App\Controllers\DevPortalController@copyContent');
Router::get('/api/devportal/learner-requests', 'eSpace\App\Controllers\DevPortalController@learnerRequests');
Router::put('/api/devportal/learner-requests/{id}', 'eSpace\App\Controllers\DevPortalController@updateLearnerRequest');
Router::post('/api/devportal/learner-requests/{id}/activate', 'eSpace\App\Controllers\DevPortalController@activateLearner');
Router::post('/api/devportal/independent-students', 'eSpace\App\Controllers\DevPortalController@createIndependentStudent');
Router::post('/api/devportal/learner-requests/{id}/reply', 'eSpace\App\Controllers\DevPortalController@replyToLearner');
Router::get('/api/devportal/audit', 'eSpace\App\Controllers\DevPortalController@audit_log');
Router::get('/api/devportal/updates', 'eSpace\App\Controllers\DevPortalController@updates');
Router::post('/api/devportal/updates/run', 'eSpace\App\Controllers\DevPortalController@runUpdates');
Router::post('/api/devportal/updates/baseline', 'eSpace\App\Controllers\DevPortalController@baselineUpdates');
Router::get('/api/maintenance', 'eSpace\App\Controllers\DevPortalController@publicMaintenance');
Router::get('/api/devportal/maintenance', 'eSpace\App\Controllers\DevPortalController@maintenance');
Router::post('/api/devportal/maintenance', 'eSpace\App\Controllers\DevPortalController@setMaintenance');
Router::get('/api/devportal/login-slides', 'eSpace\App\Controllers\DevPortalController@loginSlides');
Router::post('/api/devportal/login-slides', 'eSpace\App\Controllers\DevPortalController@uploadLoginSlide');
Router::post('/api/devportal/login-slides/reorder', 'eSpace\App\Controllers\DevPortalController@reorderLoginSlides');
Router::delete('/api/devportal/login-slides/{id}', 'eSpace\App\Controllers\DevPortalController@deleteLoginSlide');
// Headline totals for the public website (no personal data)
Router::get('/api/public/stats', 'eSpace\App\Controllers\PublicStatsController@index');
// Student Voice (the school's anonymous feedback system) reads who teaches whom - with its own
// secret key (STUDENT_VOICE_API_KEY), never a sign-in. Off when the key isn't set.
Router::get('/api/integrations/student-voice/teaching', 'eSpace\App\Controllers\Integrations\StudentVoiceController@teaching');
// Sign-in hand-off to Tusome AI: a signed, 2-minute, one-use pass (off unless TUSOME_AI_SSO_SECRET is set)
Router::get('/api/integrations/tusome-ai/sso', 'eSpace\App\Controllers\Integrations\TusomeAiController@sso');
// A parent's private weekly view of their child (the token is the key - see ParentLinkController)
Router::get('/api/parent/{token}', 'eSpace\App\Controllers\ParentViewController@show');
Router::get('/api/parent/{token}/report-card/{termId}', 'eSpace\App\Controllers\ParentViewController@reportCard');

// BBB logoutURL target - a real browser navigation (BBB redirects the top-level window here), not
// a JSON API call, so it's outside the /api + auth-middleware group: it checks the session itself
// and always responds with an HTTP redirect, authenticated or not. See LiveClassReturnController.
Router::get('/live-class/return', 'eSpace\App\Controllers\LiveClassReturnController@handle');

// Protected routes (authentication required)
Router::group(['prefix' => '/api', 'middleware' => ['auth']], function () {
    // Evidence attached to a case: its reporter, HODs and admins (CaseController::file)
    Router::get('/cases/files/{id}', 'eSpace\App\Controllers\CaseController@file');
    // Every case, for HODs and admins: by learner, the disciplinary report; admins resolve, the super admin deletes
    Router::get('/case-records', 'eSpace\App\Controllers\CaseController@learners');
    Router::get('/case-records/scopes', 'eSpace\App\Controllers\CaseController@scopes');
    Router::get('/case-records/report', 'eSpace\App\Controllers\CaseController@report');
    Router::get('/case-records/students/{id}', 'eSpace\App\Controllers\CaseController@learnerCases');
    Router::put('/case-records/{id}', 'eSpace\App\Controllers\CaseController@update');
    Router::post('/case-records/{id}/resolve', 'eSpace\App\Controllers\CaseController@resolve');
    Router::delete('/case-records/{id}', 'eSpace\App\Controllers\CaseController@destroy');

    
    // Auth routes
    Router::post('/auth/logout', 'eSpace\App\Controllers\AuthController@logout');
    Router::post('/auth/refresh', 'eSpace\App\Controllers\AuthController@refresh');
    Router::get('/auth/me', 'eSpace\App\Controllers\AuthController@me');
    // "Log in as": back from the person's account to the admin's own (ImpersonationController)
    Router::post('/auth/stop-impersonating', 'eSpace\App\Controllers\ImpersonationController@stop');
    Router::put('/auth/profile', 'eSpace\App\Controllers\AuthController@updateProfile');
    Router::put('/auth/password', 'eSpace\App\Controllers\AuthController@changePassword');
    Router::post('/auth/profile-photo', 'eSpace\App\Controllers\AuthController@uploadProfilePhoto');

    // A short-lived link to one uploaded file, for Microsoft's Office viewer
    Router::get('/files/link', 'eSpace\App\Controllers\FileLinkController@link');

    // Notifications (shared across every role - each request is scoped to the signed-in user's
    // own id+role from the session, same pattern as the /auth/* routes above)
    // Tusome Assistant: chats about using Tusome, answering from the knowledge base (the user manual) for the asker's role
    Router::get('/assistant', 'eSpace\App\Controllers\AssistantController@index');
    Router::post('/assistant/ask', 'eSpace\App\Controllers\AssistantController@ask');
    Router::get('/notifications', 'eSpace\App\Controllers\NotificationController@index');
    Router::get('/notifications/unread-count', 'eSpace\App\Controllers\NotificationController@unreadCount');
    Router::put('/notifications/{id}/read', 'eSpace\App\Controllers\NotificationController@markAsRead');
    Router::put('/notifications/read-all', 'eSpace\App\Controllers\NotificationController@markAllAsRead');
    // Browser (Web Push) notifications for this device - see WebPushService
    Router::get('/push/public-key', 'eSpace\App\Controllers\PushController@publicKey');
    Router::post('/push/subscribe', 'eSpace\App\Controllers\PushController@subscribe');
    Router::post('/push/unsubscribe', 'eSpace\App\Controllers\PushController@unsubscribe');

    // Voice calls in Chats (CallController; the rules are in CallService)
    Router::get('/chat/calls/state', 'eSpace\App\Controllers\CallController@state');
    Router::put('/chat/calls/preference', 'eSpace\App\Controllers\CallController@preference');
    Router::get('/chat/calls/options/{id}', 'eSpace\App\Controllers\CallController@options');
    Router::post('/chat/calls/request', 'eSpace\App\Controllers\CallController@request');
    Router::post('/chat/calls', 'eSpace\App\Controllers\CallController@start');
    Router::get('/chat/calls/{id}', 'eSpace\App\Controllers\CallController@poll');
    Router::post('/chat/calls/{id}/answer', 'eSpace\App\Controllers\CallController@answer');
    Router::post('/chat/calls/{id}/signal', 'eSpace\App\Controllers\CallController@signal');
    Router::post('/chat/calls/{id}/recording', 'eSpace\App\Controllers\CallController@record');
    Router::post('/chat/calls/{id}/end', 'eSpace\App\Controllers\CallController@end');

    // Student routes
    Router::group(['prefix' => '/student', 'middleware' => ['role:student']], function () {
        // Exam countdown and revision plan; my notes (to read and download)
        Router::get('/my-notes', 'eSpace\App\Controllers\Student\MyNotesController@index');
        Router::delete('/my-notes/{id}', 'eSpace\App\Controllers\Student\MyNotesController@delete');
        // Questions and answers on eNote topics
        Router::get('/enotes/{id}/questions', 'eSpace\App\Controllers\ENoteQuestionController@index');
        Router::post('/enotes/{id}/questions', 'eSpace\App\Controllers\ENoteQuestionController@ask');
        Router::post('/enote-questions/{id}/answers', 'eSpace\App\Controllers\ENoteQuestionController@answer');
        Router::delete('/enote-questions/{id}', 'eSpace\App\Controllers\ENoteQuestionController@deleteQuestion');
        Router::delete('/enote-answers/{id}', 'eSpace\App\Controllers\ENoteQuestionController@deleteAnswer');
        // Noticeboard (same for every role - see NoticeController)
        Router::get('/notices', 'eSpace\App\Controllers\NoticeController@index');
        Router::get('/notices/options', 'eSpace\App\Controllers\NoticeController@options');
        Router::post('/notices', 'eSpace\App\Controllers\NoticeController@store');
        Router::post('/notices/{id}/read', 'eSpace\App\Controllers\NoticeController@read');
        Router::get('/notices/{id}/readers', 'eSpace\App\Controllers\NoticeController@readers');
        Router::post('/notices/{id}/hidden', 'eSpace\App\Controllers\NoticeController@setHidden');
        Router::delete('/notices/{id}', 'eSpace\App\Controllers\NoticeController@destroy');
        // Dashboard
        Router::get('/dashboard', 'eSpace\App\Controllers\Student\DashboardController@index');
        // Student Voice: the dashboard button, and a one-use link that opens it signed in
        Router::get('/student-voice', 'eSpace\App\Controllers\Student\StudentVoiceController@status');
        Router::post('/student-voice/link', 'eSpace\App\Controllers\Student\StudentVoiceController@link');
        Router::get('/mastery', 'eSpace\App\Controllers\Student\MasteryController@index');
        Router::get('/next-steps', 'eSpace\App\Controllers\Student\NextStepsController@index');
        // Live Quiz (join with the teacher's code) and Daily Revision
        Router::get('/live-quiz/available', 'eSpace\App\Controllers\Student\LiveQuizController@available');
        Router::post('/live-quiz/join', 'eSpace\App\Controllers\Student\LiveQuizController@join');
        Router::get('/live-quiz/{id}', 'eSpace\App\Controllers\Student\LiveQuizController@show');
        Router::post('/live-quiz/{id}/answer', 'eSpace\App\Controllers\Student\LiveQuizController@answer');
        // Ask my notes (answers from the learner's own eNotes) and My path (A Level combinations and careers)
        Router::get('/ask-notes', 'eSpace\App\Controllers\Student\AskNotesController@index');
        Router::post('/ask-notes', 'eSpace\App\Controllers\Student\AskNotesController@ask');
        Router::get('/my-path', 'eSpace\App\Controllers\Student\MyPathController@index');
        Router::get('/revision', 'eSpace\App\Controllers\Student\RevisionController@index');
        Router::post('/revision/answer', 'eSpace\App\Controllers\Student\RevisionController@answer');
        Router::post('/revision/finish', 'eSpace\App\Controllers\Student\RevisionController@finish');
        Router::get('/exam-plan', 'eSpace\App\Controllers\Student\ExamPlanController@index');
        Router::post('/exam-plan/done', 'eSpace\App\Controllers\Student\ExamPlanController@done');
        // Students helping students
        Router::get('/helpers', 'eSpace\App\Controllers\Student\PeerHelpController@index');
        Router::put('/helpers/subjects/{id}', 'eSpace\App\Controllers\Student\PeerHelpController@offer');
        Router::post('/helpers/requests', 'eSpace\App\Controllers\Student\PeerHelpController@ask');
        Router::post('/helpers/requests/{id}/{what}', 'eSpace\App\Controllers\Student\PeerHelpController@act');
        Router::get('/today', 'eSpace\App\Controllers\Student\RevisionController@today');
        Router::get('/mistakes', 'eSpace\App\Controllers\Student\RevisionController@mistakes');
        Router::post('/mistakes/fixed', 'eSpace\App\Controllers\Student\RevisionController@fixed');
        // The weekly class challenge, questions made by students, and help with one eNote page
        Router::get('/challenge', 'eSpace\App\Controllers\Student\ChallengeController@index');
        Router::post('/challenge/start', 'eSpace\App\Controllers\Student\ChallengeController@start');
        Router::post('/challenge/answer', 'eSpace\App\Controllers\Student\ChallengeController@answer');
        Router::get('/made-by-us', 'eSpace\App\Controllers\PracticeItemController@mine');
        Router::post('/made-by-us', 'eSpace\App\Controllers\PracticeItemController@store');
        Router::delete('/made-by-us/{id}', 'eSpace\App\Controllers\PracticeItemController@deleteMine');
        Router::get('/enotes/topics/{id}/lost', 'eSpace\App\Controllers\Student\PageHelpController@lostPages');
        Router::put('/enotes/pages/{id}/lost', 'eSpace\App\Controllers\Student\PageHelpController@setLost');
        Router::post('/enotes/pages/{id}/simple', 'eSpace\App\Controllers\Student\PageHelpController@simple');
        Router::post('/support-groups/{id}/revised', 'eSpace\App\Controllers\Student\NextStepsController@revised');
        Router::get('/growth', 'eSpace\App\Controllers\Student\GrowthController@index');
        Router::get('/competency-report', 'eSpace\App\Controllers\CompetencyReportController@mine');

        // Academic History
        Router::get('/academic-history', 'eSpace\App\Controllers\Student\AcademicHistoryController@index');

        // Classes
        Router::get('/classes', 'eSpace\App\Controllers\Student\ClassController@index');
        Router::get('/classes/{id}/students', 'eSpace\App\Controllers\Student\ClassController@students');

        // Live Classes (BigBlueButton)
        Router::get('/live-classes', 'eSpace\App\Controllers\Student\LiveClassController@index');
        Router::post('/live-classes/{id}/join', 'eSpace\App\Controllers\Student\LiveClassController@join');
        Router::post('/live-classes/{id}/leave', 'eSpace\App\Controllers\Student\LiveClassController@leave');
        Router::get('/live-classes/{id}/recordings', 'eSpace\App\Controllers\Student\LiveClassController@recordings');

        // Assignments
        Router::get('/assignments', 'eSpace\App\Controllers\Student\AssignmentController@index');
        Router::get('/assignments/new-count', 'eSpace\App\Controllers\Student\AssignmentController@newCount');
        Router::get('/assignments/{id}', 'eSpace\App\Controllers\Student\AssignmentController@show');
        Router::post('/assignments/{id}/submit', 'eSpace\App\Controllers\Student\AssignmentController@submit');
        
        // eLibrary
        Router::get('/library', 'eSpace\App\Controllers\Student\LibraryController@index');
        Router::get('/library/{id}', 'eSpace\App\Controllers\Student\LibraryController@show');
        Router::post('/library/{id}/progress', 'eSpace\App\Controllers\Student\LibraryController@updateProgress');
        Router::get('/library/books/{bookId}/notes', 'eSpace\App\Controllers\Student\PageNoteController@listLibraryNotes');
        Router::get('/library/books/{bookId}/pages/{pageNumber}/note', 'eSpace\App\Controllers\Student\PageNoteController@getLibraryNote');
        Router::put('/library/books/{bookId}/pages/{pageNumber}/note', 'eSpace\App\Controllers\Student\PageNoteController@saveLibraryNote');

        // Videos
        Router::get('/videos', 'eSpace\App\Controllers\Student\VideoController@index');
        Router::get('/videos/{id}', 'eSpace\App\Controllers\Student\VideoController@show');
        Router::post('/videos/{id}/watch-progress', 'eSpace\App\Controllers\Student\VideoController@recordWatchProgress');

        // eNotes Module (Professional - topics and pages)
        Router::get('/enotes/topics', 'eSpace\App\Controllers\Student\ENoteController@index');
        // ICT Lab - best scores, linked notes, finished attempts
        Router::get('/ict-lab', 'eSpace\App\Controllers\IctLabController@studentIndex');
        Router::post('/ict-lab/attempts', 'eSpace\App\Controllers\IctLabController@saveAttempt');
        // Publications - A level learners' work published by GP (PublicationController)
        Router::get('/publications/access', 'eSpace\App\Controllers\PublicationController@access');
        Router::get('/publications', 'eSpace\App\Controllers\PublicationController@studentIndex');
        Router::get('/enotes/topics/{id}', 'eSpace\App\Controllers\Student\ENoteController@show');
        Router::get('/simulations/play/{pid}', 'eSpace\App\Controllers\SimulationPlayerController@student');
        Router::post('/enotes/topics/{id}/progress', 'eSpace\App\Controllers\Student\ENoteController@saveProgress');
        Router::get('/enotes/topics/{topicId}/my-pages', 'eSpace\App\Controllers\Student\PageNoteController@topicPageData');
        Router::post('/enotes/pages/{pageId}/tutor-explain', 'eSpace\App\Controllers\Student\ENoteController@tutorExplain');
        Router::get('/enotes/pages/{pageId}/note', 'eSpace\App\Controllers\Student\PageNoteController@getEnoteNote');
        Router::get('/enotes/topics/{id}/explanations', 'eSpace\App\Controllers\ENoteExplanationController@mine');
        Router::put('/enotes/pages/{pageId}/explanation', 'eSpace\App\Controllers\ENoteExplanationController@save');
        Router::put('/enotes/pages/{pageId}/note', 'eSpace\App\Controllers\Student\PageNoteController@saveEnoteNote');
        Router::get('/enotes/pages/{pageId}/highlights', 'eSpace\App\Controllers\Student\PageHighlightController@index');
        Router::post('/enotes/pages/{pageId}/highlights', 'eSpace\App\Controllers\Student\PageHighlightController@create');
        Router::delete('/enotes/highlights/{highlightId}', 'eSpace\App\Controllers\Student\PageHighlightController@delete');

        // Constructs (read-only)
        Router::get('/constructs', 'eSpace\App\Controllers\Student\ConstructController@index');
        Router::get('/constructs/{id}', 'eSpace\App\Controllers\Student\ConstructController@show');

        // Item Bank
        Router::get('/itembank', 'eSpace\App\Controllers\Student\ItemBankController@index');
        Router::get('/itembank/{id}/paper', 'eSpace\App\Controllers\ItemBankPaperController@studentPaper');
        Router::post('/itembank/{id}/pages/{n}/answer', 'eSpace\App\Controllers\ItemBankPaperController@answer');
        Router::get('/enotes/topics/{id}/practice', 'eSpace\App\Controllers\ItemBankPaperController@enotePractice');
        // a written paper against the clock
        Router::get('/itembank/{id}/sitting', 'eSpace\App\Controllers\Student\PaperSittingController@show');
        Router::post('/itembank/{id}/sitting', 'eSpace\App\Controllers\Student\PaperSittingController@start');
        Router::get('/paper-sittings/{id}', 'eSpace\App\Controllers\Student\PaperSittingController@review');
        Router::put('/paper-sittings/{id}', 'eSpace\App\Controllers\Student\PaperSittingController@save');
        Router::post('/paper-sittings/{id}/finish', 'eSpace\App\Controllers\Student\PaperSittingController@finish');
        Router::put('/paper-sittings/{id}/marks', 'eSpace\App\Controllers\Student\PaperSittingController@marks');
        Router::get('/itembank/{id}/notes', 'eSpace\App\Controllers\Student\PageNoteController@listItemBankNotes');
        Router::get('/itembank/{id}/pages/{pageNumber}/note', 'eSpace\App\Controllers\Student\PageNoteController@getItemBankNote');
        Router::put('/itembank/{id}/pages/{pageNumber}/note', 'eSpace\App\Controllers\Student\PageNoteController@saveItemBankNote');
        Router::get('/itembank/{id}', 'eSpace\App\Controllers\Student\ItemBankController@show');
        
        // Chat
        Router::get('/study-groups', 'eSpace\App\Controllers\Student\StudyGroupController@index');
        Router::post('/study-groups', 'eSpace\App\Controllers\Student\StudyGroupController@create');
        Router::put('/study-groups/{id}', 'eSpace\App\Controllers\Student\StudyGroupController@update');
        Router::post('/study-groups/{id}/leave', 'eSpace\App\Controllers\Student\StudyGroupController@leave');
        Router::get('/chat/contacts', 'eSpace\App\Controllers\Student\ChatController@contacts');
        Router::get('/chat/classes', 'eSpace\App\Controllers\Student\ChatController@classes');
        Router::get('/chat/conversations', 'eSpace\App\Controllers\Student\ChatController@conversations');
        Router::get('/chat/unread-count', 'eSpace\App\Controllers\Student\ChatController@unreadCount');
        Router::get('/chat/conversations/{id}', 'eSpace\App\Controllers\Student\ChatController@messages');
        Router::post('/chat/conversations/{id}/send', 'eSpace\App\Controllers\Student\ChatController@sendMessage');
        Router::post('/chat/conversations/{id}/clear', 'eSpace\App\Controllers\Student\ChatController@clearChat');
        Router::post('/chat/conversations/{id}/delete-messages', 'eSpace\App\Controllers\Student\ChatController@deleteMessages');
        Router::post('/chat/conversations/{id}/block', 'eSpace\App\Controllers\Student\ChatController@block');
        Router::post('/chat/conversations/{id}/activity', 'eSpace\App\Controllers\Student\ChatController@activity');
        Router::post('/chat/conversations', 'eSpace\App\Controllers\Student\ChatController@createConversation');

        // Global search (shared eSpace\App\Controllers\SearchController - see notes there)
        Router::get('/search', 'eSpace\App\Controllers\SearchController@index');
        Router::get('/search/suggestions', 'eSpace\App\Controllers\SearchController@suggestions');

        // The student's own activity report (what they did and did not do over a period)
        Router::get('/reports/activity', 'eSpace\App\Controllers\Student\ActivityReportController@activity');

        // Report Cards (CBC assessment report - own reports only, read-only)
        Router::get('/report-cards/access', 'eSpace\App\Controllers\Student\ReportCardController@access');
        Router::get('/report-cards/latest', 'eSpace\App\Controllers\Student\ReportCardController@latest');
        Router::get('/report-cards/terms', 'eSpace\App\Controllers\Student\ReportCardController@listTerms');
        Router::get('/report-cards', 'eSpace\App\Controllers\Student\ReportCardController@index');
        Router::get('/report-cards/{termId}', 'eSpace\App\Controllers\Student\ReportCardController@show');

        // Rewards & Badges (own awards only, read-only - the automatic engine decides these)
        Router::get('/awards/summary', 'eSpace\App\Controllers\Student\AwardController@summary');
        Router::get('/awards', 'eSpace\App\Controllers\Student\AwardController@index');

        // Virtual Lab (own attempts only - experiments published to the student's own class)
        Router::get('/virtual-lab/playground/notebook', 'eSpace\App\Controllers\VirtualLab\PlaygroundNotebookController@index');
        Router::post('/virtual-lab/playground/notebook', 'eSpace\App\Controllers\VirtualLab\PlaygroundNotebookController@store');
        Router::delete('/virtual-lab/playground/notebook/{entryId}', 'eSpace\App\Controllers\VirtualLab\PlaygroundNotebookController@destroy');
        Router::get('/virtual-lab/objects', 'eSpace\App\Controllers\Student\VirtualLabController@objects');
        Router::get('/virtual-lab/assignments', 'eSpace\App\Controllers\Student\VirtualLabController@assignments');
        // an experiment linked on an eNote page, in practice (any term, given to the class or not)
        Router::get('/virtual-lab/experiments/{id}', 'eSpace\App\Controllers\Student\VirtualLabController@practiceExperiment');
        Router::post('/virtual-lab/experiments/{id}/practice/action', 'eSpace\App\Controllers\Student\VirtualLabController@practiceAction');
        Router::post('/virtual-lab/assignments/{assignmentId}/start', 'eSpace\App\Controllers\Student\VirtualLabController@start');
        Router::get('/virtual-lab/attempts/{attemptId}', 'eSpace\App\Controllers\Student\VirtualLabController@show');
        Router::post('/virtual-lab/attempts/{attemptId}/action', 'eSpace\App\Controllers\Student\VirtualLabController@logAction');
        Router::post('/virtual-lab/attempts/{attemptId}/observation', 'eSpace\App\Controllers\Student\VirtualLabController@saveObservation');
        Router::post('/virtual-lab/attempts/{attemptId}/answer', 'eSpace\App\Controllers\Student\VirtualLabController@saveAnswer');
        Router::post('/virtual-lab/attempts/{attemptId}/notebook', 'eSpace\App\Controllers\Student\VirtualLabController@addNotebookEntry');
        Router::delete('/virtual-lab/attempts/{attemptId}/notebook/{entryId}', 'eSpace\App\Controllers\Student\VirtualLabController@removeNotebookEntry');
        Router::post('/virtual-lab/attempts/{attemptId}/hint', 'eSpace\App\Controllers\Student\VirtualLabController@recordHint');
        Router::post('/virtual-lab/attempts/{attemptId}/safety-mistake', 'eSpace\App\Controllers\Student\VirtualLabController@recordSafetyMistake');
        Router::post('/virtual-lab/attempts/{attemptId}/submit', 'eSpace\App\Controllers\Student\VirtualLabController@submit');
        Router::get('/virtual-lab/results', 'eSpace\App\Controllers\Student\VirtualLabController@results');
        Router::get('/virtual-lab/assignments/{assignmentId}/preview', 'eSpace\App\Controllers\Student\VirtualLabController@previewAssignment');
        Router::get('/virtual-lab/skills', 'eSpace\App\Controllers\Student\VirtualLabController@skills');
        Router::get('/virtual-lab/skills/overview', 'eSpace\App\Controllers\Student\VirtualLabController@skillsOverview');
        Router::get('/virtual-lab/skills/{skillKey}/evidence', 'eSpace\App\Controllers\Student\VirtualLabController@skillEvidence');
        Router::get('/virtual-lab/skills/{skillKey}/recommendations', 'eSpace\App\Controllers\Student\VirtualLabController@skillRecommendations');

        // Assignments
        Router::get('/assignments', 'eSpace\App\Controllers\Student\AssignmentController@index');
        Router::get('/assignments/{id}', 'eSpace\App\Controllers\Student\AssignmentController@show');
        Router::post('/assignments/{id}/submit', 'eSpace\App\Controllers\Student\AssignmentController@submit');
        Router::get('/assignments/{assignment_id}/submission/{submission_id}', 'eSpace\App\Controllers\Student\AssignmentController@getSubmission');
        Router::get('/assignments/{assignment_id}/result/{submission_id}', 'eSpace\App\Controllers\Student\AssignmentController@getResult');
        Router::put('/assignments/submissions/{submission_id}', 'eSpace\App\Controllers\Student\AssignmentController@submit');

        // Canvas/PDF answer annotations (student's own answer layer)
        Router::post('/assignments/questions/{questionId}/answer-annotations', 'eSpace\App\Controllers\Student\AssignmentController@saveAnswerAnnotations');
        Router::get('/assignments/questions/{questionId}/answer-annotations/{submissionId}', 'eSpace\App\Controllers\Student\AssignmentController@getAnswerAnnotations');
        Router::post('/assignments/questions/{questionId}/upload-answer-pdf', 'eSpace\App\Controllers\Student\AssignmentController@uploadAnswerAttachment');
        Router::post('/assignments/questions/{questionId}/answer-attachments', 'eSpace\App\Controllers\Student\AssignmentController@uploadAnswerAttachmentFile');
        Router::post('/assignments/questions/{questionId}/practical', 'eSpace\App\Controllers\Student\AssignmentController@savePractical');
        Router::post('/assignments/questions/{questionId}/practical/hand-in', 'eSpace\App\Controllers\Student\AssignmentController@handInPractical');
        Router::get('/assignments/questions/{questionId}/answer-attachments/{submissionId}', 'eSpace\App\Controllers\Student\AssignmentController@listAnswerAttachments');
        Router::delete('/assignments/questions/{questionId}/answer-attachments/{attachmentId}', 'eSpace\App\Controllers\Student\AssignmentController@deleteAnswerAttachment');

        // Settings
        Router::get('/settings', 'eSpace\App\Controllers\Student\SettingsController@index');
        Router::put('/settings/profile', 'eSpace\App\Controllers\Student\SettingsController@updateProfile');
        Router::put('/settings/notifications', 'eSpace\App\Controllers\Student\SettingsController@updateNotificationPreferences');
    });

    // Teacher routes
    Router::group(['prefix' => '/teacher', 'middleware' => ['role:teacher', 'must_change_password']], function () {
        // Cases: a learner's discipline record - report one, see your own (CaseController)
        Router::get('/cases/students', 'eSpace\App\Controllers\CaseController@students');
        Router::get('/cases', 'eSpace\App\Controllers\CaseController@mine');
        Router::post('/cases', 'eSpace\App\Controllers\CaseController@store');

        // Scheme of work
        Router::get('/term-copy', 'eSpace\App\Controllers\Teacher\TermCopyController@preview');
        Router::post('/term-copy', 'eSpace\App\Controllers\Teacher\TermCopyController@copy');
        Router::get('/planner', 'eSpace\App\Controllers\Teacher\PlannerController@index');
        Router::put('/planner/notes', 'eSpace\App\Controllers\Teacher\PlannerController@saveNote');
        Router::get('/scheme', 'eSpace\App\Controllers\Teacher\SchemeController@index');
        Router::post('/scheme/auto-plan', 'eSpace\App\Controllers\Teacher\SchemeController@autoPlan');
        Router::put('/scheme/{topicId}', 'eSpace\App\Controllers\Teacher\SchemeController@update');
        // Questions and answers on eNote topics
        Router::get('/enote-questions', 'eSpace\App\Controllers\ENoteQuestionController@waiting');
        Router::get('/enotes/{id}/questions', 'eSpace\App\Controllers\ENoteQuestionController@index');
        Router::post('/enote-questions/{id}/answers', 'eSpace\App\Controllers\ENoteQuestionController@answer');
        Router::post('/enote-answers/{id}/endorse', 'eSpace\App\Controllers\ENoteQuestionController@endorse');
        Router::delete('/enote-questions/{id}', 'eSpace\App\Controllers\ENoteQuestionController@deleteQuestion');
        Router::delete('/enote-answers/{id}', 'eSpace\App\Controllers\ENoteQuestionController@deleteAnswer');
        // Noticeboard (same for every role - see NoticeController)
        Router::get('/notices', 'eSpace\App\Controllers\NoticeController@index');
        Router::get('/notices/options', 'eSpace\App\Controllers\NoticeController@options');
        Router::post('/notices', 'eSpace\App\Controllers\NoticeController@store');
        Router::post('/notices/{id}/read', 'eSpace\App\Controllers\NoticeController@read');
        Router::get('/notices/{id}/readers', 'eSpace\App\Controllers\NoticeController@readers');
        Router::post('/notices/{id}/hidden', 'eSpace\App\Controllers\NoticeController@setHidden');
        Router::delete('/notices/{id}', 'eSpace\App\Controllers\NoticeController@destroy');
        // Dashboard
        Router::get('/dashboard', 'eSpace\App\Controllers\Teacher\DashboardController@index');
        Router::get('/dashboard/overview', 'eSpace\App\Controllers\Teacher\DashboardOverviewController@index');
        // The teacher's own use of Tusome, for the chart on their dashboard
        Router::get('/usage', 'eSpace\App\Controllers\Teacher\UsageController@index');
        Router::get('/usage/summary', 'eSpace\App\Controllers\Teacher\UsageController@summary');

        // Departments (a teacher in more than one department can switch their active one)
        Router::get('/departments', 'eSpace\App\Controllers\Teacher\DepartmentController@index');
        Router::put('/departments/active', 'eSpace\App\Controllers\Teacher\DepartmentController@setActive');

        // Classes
        Router::get('/classes', 'eSpace\App\Controllers\Teacher\ClassController@index');
        Router::get('/classes/academic-years', 'eSpace\App\Controllers\Teacher\ClassController@academicYears');
        Router::get('/classes/overview', 'eSpace\App\Controllers\Teacher\ClassController@overview');
        Router::get('/classes/{id}/detail', 'eSpace\App\Controllers\Teacher\ClassController@detail');
        Router::get('/classes/{id}', 'eSpace\App\Controllers\Teacher\ClassController@show');
        Router::get('/classes/{id}/students', 'eSpace\App\Controllers\Teacher\ClassController@students');
        
        // Students
        Router::get('/students/enrolled', 'eSpace\App\Controllers\Teacher\StudentController@enrolled');
        // Login slips to print, and resetting a student's forgotten password (their department)
        Router::get('/login-slips', 'eSpace\App\Controllers\LoginSlipController@index');
        Router::post('/students/{id}/reset-password', 'eSpace\App\Controllers\LoginSlipController@reset');
        Router::delete('/students/{id}', 'eSpace\App\Controllers\Teacher\StudentController@delete');
        Router::put('/students/{id}/re-enroll', 'eSpace\App\Controllers\Teacher\StudentController@reEnroll');
        
        // Live Classes (BigBlueButton)
        Router::get('/live-classes', 'eSpace\App\Controllers\Teacher\LiveClassController@index');
        Router::post('/live-classes', 'eSpace\App\Controllers\Teacher\LiveClassController@create');
        Router::get('/live-classes/preview', 'eSpace\App\Controllers\Teacher\LiveClassController@previewIndex');
        Router::get('/live-classes/{id}', 'eSpace\App\Controllers\Teacher\LiveClassController@show');
        Router::put('/live-classes/{id}', 'eSpace\App\Controllers\Teacher\LiveClassController@update');
        Router::delete('/live-classes/{id}', 'eSpace\App\Controllers\Teacher\LiveClassController@delete');
        Router::post('/live-classes/{id}/start', 'eSpace\App\Controllers\Teacher\LiveClassController@start');
        Router::post('/live-classes/{id}/end', 'eSpace\App\Controllers\Teacher\LiveClassController@end');
        Router::post('/live-classes/{id}/join', 'eSpace\App\Controllers\Teacher\LiveClassController@join');
        Router::get('/live-classes/{id}/recordings', 'eSpace\App\Controllers\Teacher\LiveClassController@recordings');
        Router::get('/live-classes/{id}/attendance', 'eSpace\App\Controllers\Teacher\LiveClassController@attendance');
        
        // Assignments
        Router::get('/assignments', 'eSpace\App\Controllers\Teacher\AssignmentController@index');
        Router::post('/assignments', 'eSpace\App\Controllers\Teacher\AssignmentController@create');
        Router::post('/assignments/bulk-delete', 'eSpace\App\Controllers\Teacher\AssignmentController@bulkDelete');
        Router::post('/assignments/bulk-export', 'eSpace\App\Controllers\Teacher\AssignmentController@bulkExport');
        Router::get('/assignments/{id}', 'eSpace\App\Controllers\Teacher\AssignmentController@show');
        Router::get('/assignments/{id}/preview', 'eSpace\App\Controllers\Teacher\AssignmentController@preview');
        Router::put('/assignments/{id}', 'eSpace\App\Controllers\Teacher\AssignmentController@update');
        Router::delete('/assignments/{id}', 'eSpace\App\Controllers\Teacher\AssignmentController@delete');
        Router::post('/assignments/{id}/publish', 'eSpace\App\Controllers\Teacher\AssignmentController@publish');
        Router::post('/assignments/{id}/duplicate', 'eSpace\App\Controllers\Teacher\AssignmentController@duplicate');
        Router::get('/assignments/{id}/duplicate-targets', 'eSpace\App\Controllers\Teacher\AssignmentController@duplicateTargets');
        Router::get('/assignments/{id}/curriculum', 'eSpace\App\Controllers\Teacher\AssignmentController@getCurriculum');
        Router::put('/assignments/{id}/curriculum', 'eSpace\App\Controllers\Teacher\AssignmentController@updateCurriculum');
        Router::get('/assignments/{id}/classes', 'eSpace\App\Controllers\Teacher\AssignmentController@getClasses');
        Router::put('/assignments/{id}/classes', 'eSpace\App\Controllers\Teacher\AssignmentController@updateClasses');
        
        // Assignment Questions
        Router::post('/assignments/{id}/questions', 'eSpace\App\Controllers\Teacher\AssignmentController@addQuestion');
        Router::put('/assignments/{id}/questions/{questionId}', 'eSpace\App\Controllers\Teacher\AssignmentController@updateQuestion');
        Router::delete('/assignments/{id}/questions/{questionId}', 'eSpace\App\Controllers\Teacher\AssignmentController@deleteQuestion');
        
        // Assignment Submissions
        Router::get('/assignments/{id}/submissions', 'eSpace\App\Controllers\Teacher\AssignmentController@submissions');
        Router::get('/assignments/{id}/submissions/{submissionId}', 'eSpace\App\Controllers\Teacher\AssignmentController@submission');
        Router::post('/assignments/{id}/submissions/{submissionId}/grade', 'eSpace\App\Controllers\Teacher\AssignmentController@grade');
        Router::post('/assignments/{id}/submissions/{submissionId}/feedback', 'eSpace\App\Controllers\Teacher\AssignmentController@feedback');

        // Marking workspace (canvas/PDF marking layer, per-question marks, status workflow)
        Router::get('/assignments/{id}/integrity', 'eSpace\App\Controllers\Teacher\MarkingController@integrity');
        Router::get('/assignments/{id}/integrity/compare', 'eSpace\App\Controllers\Teacher\MarkingController@compareScripts');
        Router::get('/assignments/{id}/marking-by-question','eSpace\App\Controllers\Teacher\MarkingController@markingByQuestion');
        Router::get('/assignments/{id}/markers', 'eSpace\App\Controllers\Teacher\MarkingController@markers');
        Router::put('/assignments/{id}/markers', 'eSpace\App\Controllers\Teacher\MarkingController@saveMarker');
        Router::post('/assignments/{id}/finish-marked', 'eSpace\App\Controllers\Teacher\MarkingController@finishMarked');
        Router::get('/shared-marking', 'eSpace\App\Controllers\Teacher\MarkingController@sharedWithMe');
        Router::get('/assignments/{id}/submissions/{submissionId}/marking', 'eSpace\App\Controllers\Teacher\MarkingController@getSubmissionForMarking');
        Router::put('/assignments/{id}/submissions/{submissionId}/marking-annotations', 'eSpace\App\Controllers\Teacher\MarkingController@saveMarkingAnnotations');
        Router::post('/assignments/{id}/submissions/{submissionId}/rotate-answer-file', 'eSpace\App\Controllers\Teacher\MarkingController@rotateAnswerFile');
        Router::put('/assignments/{id}/submissions/{submissionId}/marks', 'eSpace\App\Controllers\Teacher\MarkingController@saveQuestionMarks');
        // the AI marks against the teacher's marking guide, once the teacher allows it
        Router::get('/assignments/{id}/ai-marking', 'eSpace\App\Controllers\Teacher\AiMarkingController@status');
        Router::put('/assignments/{id}/ai-marking', 'eSpace\App\Controllers\Teacher\AiMarkingController@allow');
        Router::get('/assignments/{id}/submissions/{submissionId}/readings', 'eSpace\App\Controllers\Teacher\AiMarkingController@readings');
        Router::post('/assignments/{id}/submissions/{submissionId}/read', 'eSpace\App\Controllers\Teacher\AiMarkingController@read');
        Router::post('/assignments/{id}/submissions/{submissionId}/read/{questionId}', 'eSpace\App\Controllers\Teacher\AiMarkingController@readResult');
        Router::put('/assignments/{id}/submissions/{submissionId}/readings/{questionId}', 'eSpace\App\Controllers\Teacher\AiMarkingController@correctReading');
        Router::post('/assignments/{id}/submissions/{submissionId}/ai-mark', 'eSpace\App\Controllers\Teacher\AiMarkingController@mark');
        Router::post('/assignments/{id}/submissions/{submissionId}/collect', 'eSpace\App\Controllers\Teacher\AssignmentController@collectSubmission');
        Router::put('/assignments/{id}/submissions/{submissionId}/general-feedback', 'eSpace\App\Controllers\Teacher\MarkingController@saveGeneralFeedback');
        Router::post('/assignments/{id}/submissions/{submissionId}/voice-feedback', 'eSpace\App\Controllers\Teacher\MarkingController@saveVoiceFeedback');
        Router::delete('/assignments/{id}/submissions/{submissionId}/voice-feedback', 'eSpace\App\Controllers\Teacher\MarkingController@deleteVoiceFeedback');
        Router::post('/assignments/{id}/submissions/{submissionId}/complete-marking', 'eSpace\App\Controllers\Teacher\MarkingController@completeMarking');
        Router::post('/assignments/{id}/submissions/{submissionId}/return', 'eSpace\App\Controllers\Teacher\MarkingController@returnToStudent');
        Router::post('/assignments/{id}/submissions/{submissionId}/reopen', 'eSpace\App\Controllers\Teacher\MarkingController@reopenSubmission');
        Router::post('/assignments/{id}/redo', 'eSpace\App\Controllers\Teacher\MarkingController@redoForLearners');
        Router::post('/assignments/{id}/submissions/{submissionId}/clear-for-redo','eSpace\App\Controllers\Teacher\MarkingController@clearForRedo');

        // Dropdown Data for Assignment Builder
        Router::get('/subjects', 'eSpace\App\Controllers\Teacher\AssignmentController@subjects');
        Router::get('/streams/{classId}', 'eSpace\App\Controllers\Teacher\AssignmentController@streams');

        // Support files on an ICT assessment, for students to download
        Router::get('/assignments/{id}/resources', 'eSpace\App\Controllers\Teacher\AssignmentResourceController@index');
        Router::post('/assignments/{id}/resources', 'eSpace\App\Controllers\Teacher\AssignmentResourceController@store');
        Router::delete('/assignments/{id}/resources/{resourceId}', 'eSpace\App\Controllers\Teacher\AssignmentResourceController@destroy');
        // Question attachments (canvas/pdf_annotation questions) and teacher authoring annotations
        Router::post('/assignments/questions/{questionId}/attachment', 'eSpace\App\Controllers\Teacher\AssignmentController@uploadQuestionAttachment');
        Router::post('/assignments/questions/{questionId}/practical-starter', 'eSpace\App\Controllers\Teacher\AssignmentController@savePracticalStarter');
        Router::delete('/assignments/questions/{questionId}/practical-starter', 'eSpace\App\Controllers\Teacher\AssignmentController@savePracticalStarter');
        Router::get('/assignments/questions/{questionId}/annotations', 'eSpace\App\Controllers\Teacher\AssignmentController@getQuestionAnnotations');
        Router::put('/assignments/questions/{questionId}/annotations', 'eSpace\App\Controllers\Teacher\AssignmentController@saveQuestionAnnotations');

        // eLibrary
        Router::get('/library', 'eSpace\App\Controllers\Teacher\LibraryController@index');
        Router::post('/library', 'eSpace\App\Controllers\Teacher\LibraryController@create');
        Router::get('/library/preview', 'eSpace\App\Controllers\Teacher\LibraryController@previewIndex');
        Router::post('/library/bulk-status', 'eSpace\App\Controllers\Teacher\LibraryController@bulkStatus');
        Router::post('/library/bulk-download', 'eSpace\App\Controllers\Teacher\LibraryController@bulkDownload');
        Router::post('/library/bulk-delete', 'eSpace\App\Controllers\Teacher\LibraryController@bulkDelete');
        Router::post('/library/bulk-export', 'eSpace\App\Controllers\Teacher\LibraryController@bulkExport');
        Router::get('/library/{id}/readers', 'eSpace\App\Controllers\Teacher\LibraryController@readers');
        Router::get('/library/{id}', 'eSpace\App\Controllers\Teacher\LibraryController@show');
        Router::put('/library/{id}', 'eSpace\App\Controllers\Teacher\LibraryController@update');
        Router::post('/library/{id}/replace-file', 'eSpace\App\Controllers\Teacher\LibraryController@replaceFile');
        Router::post('/library/{id}/cover', 'eSpace\App\Controllers\Teacher\LibraryController@uploadCover');
        Router::delete('/library/{id}/cover', 'eSpace\App\Controllers\Teacher\LibraryController@deleteCover');
        Router::delete('/library/{id}', 'eSpace\App\Controllers\Teacher\LibraryController@delete');

        // Videos
        Router::get('/videos', 'eSpace\App\Controllers\Teacher\VideoController@index');
        Router::post('/videos', 'eSpace\App\Controllers\Teacher\VideoController@create');
        Router::get('/videos/preview', 'eSpace\App\Controllers\Teacher\VideoController@previewIndex');
        Router::post('/videos/bulk-status', 'eSpace\App\Controllers\Teacher\VideoController@bulkStatus');
        Router::post('/videos/bulk-delete', 'eSpace\App\Controllers\Teacher\VideoController@bulkDelete');
        Router::post('/videos/bulk-export', 'eSpace\App\Controllers\Teacher\VideoController@bulkExport');
        Router::get('/videos/{id}/viewers', 'eSpace\App\Controllers\Teacher\VideoController@viewers');
        Router::get('/videos/{id}', 'eSpace\App\Controllers\Teacher\VideoController@show');
        Router::put('/videos/{id}', 'eSpace\App\Controllers\Teacher\VideoController@update');
        Router::delete('/videos/{id}', 'eSpace\App\Controllers\Teacher\VideoController@delete');

        // eNotes Module (Professional - topics and pages)
        Router::get('/enotes/dashboard', 'eSpace\App\Controllers\Teacher\ENoteController@dashboard');
        Router::get('/enotes/assignments', 'eSpace\App\Controllers\Teacher\ENoteController@assignments');
        Router::get('/enotes/word-import', 'eSpace\App\Controllers\Teacher\ENoteController@wordImport');
        Router::get('/enotes/topics', 'eSpace\App\Controllers\Teacher\ENoteController@index');
        // ICT Lab - linking an activity's steps to the teacher's eNotes
        Router::get('/ict-lab', 'eSpace\App\Controllers\IctLabController@teacherIndex');
        Router::put('/ict-lab/links', 'eSpace\App\Controllers\IctLabController@saveLink');
        Router::delete('/ict-lab/links/{activity}/{step}', 'eSpace\App\Controllers\IctLabController@deleteLink');
        Router::get('/ict-lab/results', 'eSpace\App\Controllers\IctLabController@results');
        Router::post('/ict-lab/tasks', 'eSpace\App\Controllers\IctLabController@createTask');
        Router::delete('/ict-lab/tasks/{id}', 'eSpace\App\Controllers\IctLabController@deleteTask');
        // Publications - a GP teacher publishes an A level student's work (PublicationController)
        Router::get('/publications/access', 'eSpace\App\Controllers\PublicationController@access');
        Router::get('/publications/authors', 'eSpace\App\Controllers\PublicationController@authors');
        Router::get('/publications', 'eSpace\App\Controllers\PublicationController@teacherIndex');
        Router::post('/publications', 'eSpace\App\Controllers\PublicationController@create');
        Router::put('/publications/{id}/status', 'eSpace\App\Controllers\PublicationController@setStatus');
        Router::post('/publications/{id}', 'eSpace\App\Controllers\PublicationController@update');
        Router::delete('/publications/{id}', 'eSpace\App\Controllers\PublicationController@delete');
        Router::post('/enotes/topics', 'eSpace\App\Controllers\Teacher\ENoteController@create');
        Router::get('/enotes/preview', 'eSpace\App\Controllers\Teacher\ENoteController@previewIndex');
        Router::get('/enotes/preview/topics/{id}', 'eSpace\App\Controllers\Teacher\ENoteController@previewShow');
        Router::get('/enotes/topics/{id}', 'eSpace\App\Controllers\Teacher\ENoteController@show');
        Router::get('/enotes/topics/{id}/insights', 'eSpace\App\Controllers\Teacher\ENoteInsightsController@show');
        Router::get('/enotes/topics/{id}/explanations', 'eSpace\App\Controllers\ENoteExplanationController@forTeacher');
        Router::get('/enotes/topics/{id}/history', 'eSpace\App\Controllers\Teacher\ENoteHistoryController@index');
        Router::get('/enotes/history/{id}', 'eSpace\App\Controllers\Teacher\ENoteHistoryController@show');
        Router::get('/enotes/topics/{id}/readers', 'eSpace\App\Controllers\Teacher\ENoteController@readers');
        Router::put('/enotes/topics/{id}/share', 'eSpace\App\Controllers\Teacher\ENoteController@share');
        Router::get('/enotes/shared', 'eSpace\App\Controllers\Teacher\ENoteController@sharedIndex');
        Router::post('/enotes/shared/{id}/copy', 'eSpace\App\Controllers\Teacher\ENoteController@copyShared');
        Router::put('/enotes/topics/{id}', 'eSpace\App\Controllers\Teacher\ENoteController@update');
        Router::delete('/enotes/topics/{id}', 'eSpace\App\Controllers\Teacher\ENoteController@delete');
        Router::post('/enotes/topics/{id}/publish', 'eSpace\App\Controllers\Teacher\ENoteController@publish');
        Router::post('/enotes/topics/{id}/unpublish', 'eSpace\App\Controllers\Teacher\ENoteController@unpublish');
        Router::post('/enotes/topics/{id}/archive', 'eSpace\App\Controllers\Teacher\ENoteController@archive');
        Router::post('/enotes/topics/bulk-status', 'eSpace\App\Controllers\Teacher\ENoteController@bulkStatus');
        Router::post('/enotes/topics/shelf-order', 'eSpace\App\Controllers\Teacher\ENoteController@shelfOrder');
        Router::post('/enotes/topics/bulk-delete', 'eSpace\App\Controllers\Teacher\ENoteController@bulkDelete');
        Router::post('/enotes/topics/bulk-export', 'eSpace\App\Controllers\Teacher\ENoteController@bulkExport');
        Router::post('/enotes/topics/{id}/duplicate', 'eSpace\App\Controllers\Teacher\ENoteController@duplicateTopic');
        Router::put('/enotes/topics/{id}/narration-voice', 'eSpace\App\Controllers\Teacher\ENoteController@updateNarrationVoice');
        Router::post('/enotes/pages/{pageId}/narration', 'eSpace\App\Controllers\Teacher\ENoteController@generatePageNarration');
        Router::post('/enotes/topics/{topic_id}/pages', 'eSpace\App\Controllers\Teacher\ENoteController@createPage');
        Router::put('/enotes/pages/{id}', 'eSpace\App\Controllers\Teacher\ENoteController@updatePage');
        Router::put('/enotes/pages/{id}/lab', 'eSpace\App\Controllers\Teacher\ENoteController@setPageLab');

        // Simulation Studio (static paths before /simulations/{id})
        Router::get('/simulations', 'eSpace\App\Controllers\Teacher\SimulationController@index');
        Router::post('/simulations', 'eSpace\App\Controllers\Teacher\SimulationController@store');
        Router::get('/simulations/picker', 'eSpace\App\Controllers\Teacher\SimulationController@picker');
        Router::get('/simulations/subjects', 'eSpace\App\Controllers\Teacher\SimulationController@subjects');
        Router::get('/simulations/enotes', 'eSpace\App\Controllers\Teacher\SimulationController@enotes');
        Router::get('/simulations/enotes/{topicId}/pages', 'eSpace\App\Controllers\Teacher\SimulationController@enotePages');
        Router::get('/simulations/pages/{pageId}', 'eSpace\App\Controllers\Teacher\SimulationController@pagePlacements');
        Router::post('/simulations/placements/update-version', 'eSpace\App\Controllers\Teacher\SimulationController@updateVersions');
        Router::put('/simulations/placements/{pid}', 'eSpace\App\Controllers\Teacher\SimulationController@updatePlacement');
        Router::post('/simulations/placements/{pid}/move', 'eSpace\App\Controllers\Teacher\SimulationController@movePlacement');
        Router::delete('/simulations/placements/{pid}', 'eSpace\App\Controllers\Teacher\SimulationController@deletePlacement');
        Router::get('/simulations/play/{pid}', 'eSpace\App\Controllers\SimulationPlayerController@teacher');
        Router::get('/simulations/{id}', 'eSpace\App\Controllers\Teacher\SimulationController@show');
        Router::put('/simulations/{id}', 'eSpace\App\Controllers\Teacher\SimulationController@update');
        Router::delete('/simulations/{id}', 'eSpace\App\Controllers\Teacher\SimulationController@destroy');
        Router::post('/simulations/{id}/duplicate', 'eSpace\App\Controllers\Teacher\SimulationController@duplicate');
        Router::post('/simulations/{id}/publish', 'eSpace\App\Controllers\Teacher\SimulationController@publish');
        Router::get('/simulations/{id}/versions/{vid}', 'eSpace\App\Controllers\Teacher\SimulationController@version');
        Router::post('/simulations/{id}/versions/{vid}/restore', 'eSpace\App\Controllers\Teacher\SimulationController@restore');
        Router::get('/simulations/{id}/placements', 'eSpace\App\Controllers\Teacher\SimulationController@placements');
        Router::post('/simulations/{id}/placements', 'eSpace\App\Controllers\Teacher\SimulationController@addPlacement');
        Router::delete('/enotes/pages/{id}', 'eSpace\App\Controllers\Teacher\ENoteController@deletePage');
        Router::post('/enotes/pages/{id}/duplicate', 'eSpace\App\Controllers\Teacher\ENoteController@duplicatePage');
        Router::post('/enotes/topics/{topic_id}/reorder', 'eSpace\App\Controllers\Teacher\ENoteController@reorderPages');

        // eNotes Curriculum browsing (admin-authored, read-only here)
        Router::get('/enotes/curriculum/meta', 'eSpace\App\Controllers\Teacher\ENoteCurriculumController@meta');
        Router::get('/enotes/curriculum/topics/{id}', 'eSpace\App\Controllers\Teacher\ENoteCurriculumController@showTopic');

        // Constructs (read-only - "pick from what admin saved")
        Router::get('/constructs', 'eSpace\App\Controllers\Teacher\ConstructController@index');
        Router::get('/constructs/{id}', 'eSpace\App\Controllers\Teacher\ConstructController@show');

        // eNotes Image Upload
        Router::post('/enotes/upload-image', 'eSpace\App\Controllers\Teacher\ENoteImageController@upload');
        Router::post('/enotes/upload-video', 'eSpace\App\Controllers\Teacher\ENoteVideoController@upload');
        // Item Bank
        Router::get('/itembank', 'eSpace\App\Controllers\Teacher\ItemBankController@index');
        Router::post('/itembank', 'eSpace\App\Controllers\Teacher\ItemBankController@create');
        Router::get('/itembank/preview', 'eSpace\App\Controllers\Teacher\ItemBankController@previewIndex');
        Router::post('/itembank/bulk-status', 'eSpace\App\Controllers\Teacher\ItemBankController@bulkStatus');
        Router::post('/itembank/bulk-download', 'eSpace\App\Controllers\Teacher\ItemBankController@bulkDownload');
        Router::post('/itembank/bulk-delete', 'eSpace\App\Controllers\Teacher\ItemBankController@bulkDelete');
        Router::post('/itembank/bulk-export', 'eSpace\App\Controllers\Teacher\ItemBankController@bulkExport');
        Router::get('/itembank/linkable', 'eSpace\App\Controllers\ItemBankPaperController@linkable');
        Router::get('/itembank/{id}/pages', 'eSpace\App\Controllers\ItemBankPaperController@pages');
        Router::get('/itembank/{id}/paper', 'eSpace\App\Controllers\ItemBankPaperController@teacherPaper');
        Router::post('/itembank/{id}/pages/reorder', 'eSpace\App\Controllers\ItemBankPaperController@reorder');
        Router::post('/itembank/{id}/pages', 'eSpace\App\Controllers\ItemBankPaperController@addPage');
        Router::put('/itembank/pages/{pageId}', 'eSpace\App\Controllers\ItemBankPaperController@updatePage');
        Router::delete('/itembank/pages/{pageId}', 'eSpace\App\Controllers\ItemBankPaperController@deletePage');
        Router::get('/enotes/pages/{pageId}/items', 'eSpace\App\Controllers\ItemBankPaperController@enotePageItems');
        Router::put('/enotes/pages/{pageId}/items', 'eSpace\App\Controllers\ItemBankPaperController@saveEnotePageItems');
        Router::get('/itembank/{id}/readers', 'eSpace\App\Controllers\Teacher\ItemBankController@readers');
        Router::get('/itembank/{id}', 'eSpace\App\Controllers\Teacher\ItemBankController@show');
        Router::get('/class-map/options', 'eSpace\App\Controllers\Teacher\ClassMapController@options');
        Router::get('/class-map', 'eSpace\App\Controllers\Teacher\ClassMapController@index');
        Router::post('/aoi-scenarios', 'eSpace\App\Controllers\Teacher\AoiScenarioController@suggest');
        Router::get('/aoi-scenarios/result', 'eSpace\App\Controllers\Teacher\AoiScenarioController@result');
        Router::get('/question-bank', 'eSpace\App\Controllers\Teacher\QuestionBankController@index');
        Router::get('/students/{id}/competency-report', 'eSpace\App\Controllers\CompetencyReportController@forStudent');
        Router::get('/support-groups', 'eSpace\App\Controllers\Teacher\SupportGroupController@index');
        // Live Quiz (run an assessment's choice questions live) and the early-warning list
        Router::get('/live-quiz/assessments', 'eSpace\App\Controllers\Teacher\LiveQuizController@assessments');
        Router::post('/live-quizzes', 'eSpace\App\Controllers\Teacher\LiveQuizController@store');
        Router::get('/live-quizzes/{id}', 'eSpace\App\Controllers\Teacher\LiveQuizController@show');
        Router::post('/live-quizzes/{id}/advance', 'eSpace\App\Controllers\Teacher\LiveQuizController@advance');
        Router::post('/live-quizzes/{id}/save', 'eSpace\App\Controllers\Teacher\LiveQuizController@save');
        Router::get('/early-warning', 'eSpace\App\Controllers\Teacher\EarlyWarningController@index');
        // Teach next: what to do this week; and the questions students write
        Router::get('/teach-next', 'eSpace\App\Controllers\Teacher\TeachNextController@index');
        Router::post('/lost-pages/{pageId}/taught', 'eSpace\App\Controllers\Teacher\TeachNextController@taught');
        Router::get('/made-by-us', 'eSpace\App\Controllers\PracticeItemController@forTeacher');
        Router::post('/made-by-us', 'eSpace\App\Controllers\PracticeItemController@storeByTeacher');
        Router::get('/question-drafts/topics', 'eSpace\App\Controllers\Teacher\QuestionDraftController@topics');
        Router::post('/question-drafts', 'eSpace\App\Controllers\Teacher\QuestionDraftController@start');
        Router::get('/question-drafts/result', 'eSpace\App\Controllers\Teacher\QuestionDraftController@result');
        Router::put('/made-by-us/{id}/review', 'eSpace\App\Controllers\PracticeItemController@review');
        Router::delete('/made-by-us/{id}', 'eSpace\App\Controllers\PracticeItemController@deleteByTeacher');
        // Comment bank for marking
        Router::get('/comment-bank', 'eSpace\App\Controllers\Teacher\CommentBankController@index');
        Router::post('/comment-bank', 'eSpace\App\Controllers\Teacher\CommentBankController@store');
        Router::post('/comment-bank/{id}/used', 'eSpace\App\Controllers\Teacher\CommentBankController@used');
        Router::delete('/comment-bank/{id}', 'eSpace\App\Controllers\Teacher\CommentBankController@destroy');
        Router::post('/support-groups', 'eSpace\App\Controllers\Teacher\SupportGroupController@store');
        Router::post('/support-groups/{id}/remind', 'eSpace\App\Controllers\Teacher\SupportGroupController@remind');
        Router::put('/support-groups/{id}/close', 'eSpace\App\Controllers\Teacher\SupportGroupController@close');
        Router::get('/coverage', 'eSpace\App\Controllers\Teacher\CoverageController@index');
        Router::post('/coverage/relink', 'eSpace\App\Controllers\Teacher\CoverageController@relink');
        Router::get('/itembank/{id}/curriculum', 'eSpace\App\Controllers\Teacher\ItemBankController@getCurriculum');
        Router::put('/itembank/{id}/curriculum', 'eSpace\App\Controllers\Teacher\ItemBankController@updateCurriculum');
        Router::post('/itembank/{id}/cover', 'eSpace\App\Controllers\Teacher\ItemBankController@uploadCover');
        Router::delete('/itembank/{id}/cover', 'eSpace\App\Controllers\Teacher\ItemBankController@deleteCover');
        Router::put('/itembank/{id}', 'eSpace\App\Controllers\Teacher\ItemBankController@update');
        Router::delete('/itembank/{id}', 'eSpace\App\Controllers\Teacher\ItemBankController@delete');
        
        // Chat
        Router::get('/chat/contacts', 'eSpace\App\Controllers\Teacher\ChatController@contacts');
        Router::get('/chat/conversations', 'eSpace\App\Controllers\Teacher\ChatController@conversations');
        Router::get('/chat/unread-count', 'eSpace\App\Controllers\Teacher\ChatController@unreadCount');
        Router::get('/chat/conversations/{id}', 'eSpace\App\Controllers\Teacher\ChatController@messages');
        Router::post('/chat/conversations/{id}/send', 'eSpace\App\Controllers\Teacher\ChatController@sendMessage');
        Router::post('/chat/conversations/{id}/clear', 'eSpace\App\Controllers\Teacher\ChatController@clearChat');
        Router::post('/chat/conversations/{id}/block', 'eSpace\App\Controllers\Teacher\ChatController@block');
        Router::post('/chat/conversations/{id}/activity', 'eSpace\App\Controllers\Teacher\ChatController@activity');
        Router::post('/chat/conversations', 'eSpace\App\Controllers\Teacher\ChatController@createConversation');
        Router::post('/chat/clear-all', 'eSpace\App\Controllers\Teacher\ChatController@clearAll');
        Router::get('/chat/classes', 'eSpace\App\Controllers\Teacher\ChatController@classes');
        Router::post('/chat/class-message', 'eSpace\App\Controllers\Teacher\ChatController@classMessage');
        // a class teacher reads their own stream's chats (read only)
        Router::get('/chat/streams', 'eSpace\App\Controllers\Teacher\StreamChatController@streams');
        Router::get('/chat/streams/conversations', 'eSpace\App\Controllers\Teacher\StreamChatController@conversations');
        Router::get('/chat/streams/conversations/{id}', 'eSpace\App\Controllers\Teacher\StreamChatController@messages');

        // Global search (shared eSpace\App\Controllers\SearchController - see notes there)
        Router::get('/search', 'eSpace\App\Controllers\SearchController@index');
        Router::get('/search/suggestions', 'eSpace\App\Controllers\SearchController@suggestions');

        // Reports

        // Engagement analytics (eNotes/library/item-bank read, video watched, live-class attendance)
        Router::get('/analytics/engagement', 'eSpace\App\Controllers\Teacher\AnalyticsController@engagement');

        // Report Cards (CBC assessment report)
        Router::get('/report-cards/access', 'eSpace\App\Controllers\Teacher\ReportCardController@access');
        Router::get('/report-cards/learners', 'eSpace\App\Controllers\Teacher\ReportCardController@learners');
        Router::get('/report-cards/terms', 'eSpace\App\Controllers\Teacher\ReportCardController@listTerms');
        Router::get('/report-cards/students', 'eSpace\App\Controllers\Teacher\ReportCardController@listStudents');
        Router::get('/report-cards/my-subjects', 'eSpace\App\Controllers\Teacher\ReportCardController@listMySubjects');
        Router::get('/report-cards/class-summary/subjects', 'eSpace\App\Controllers\Teacher\ReportCardController@classSummarySubjects');
        Router::get('/report-cards/class-summary', 'eSpace\App\Controllers\Teacher\ReportCardController@classSummary');
        Router::post('/report-cards/{studentId}/{termId}/subjects/{subjectId}/generate', 'eSpace\App\Controllers\Teacher\ReportCardController@generateSubject');
        Router::post('/report-cards/{studentId}/{termId}/generate', 'eSpace\App\Controllers\Teacher\ReportCardController@generateFull');
        Router::put('/report-cards/{studentId}/{termId}/class-teacher-comment', 'eSpace\App\Controllers\Teacher\ReportCardController@updateClassTeacherComment');
        Router::get('/report-cards/{studentId}/{termId}', 'eSpace\App\Controllers\Teacher\ReportCardController@show');

        // Physical (offline) exams
        Router::get('/physical-exams', 'eSpace\App\Controllers\Teacher\PhysicalAssessmentController@index');
        Router::get('/physical-exams/combined', 'eSpace\App\Controllers\Teacher\PhysicalAssessmentController@combined');
        Router::post('/physical-exams', 'eSpace\App\Controllers\Teacher\PhysicalAssessmentController@create');
        Router::put('/physical-exams/{id}', 'eSpace\App\Controllers\Teacher\PhysicalAssessmentController@update');
        Router::delete('/physical-exams/{id}', 'eSpace\App\Controllers\Teacher\PhysicalAssessmentController@delete');
        Router::get('/physical-exams/{id}/marksheet', 'eSpace\App\Controllers\Teacher\PhysicalAssessmentController@getMarksheet');
        Router::put('/physical-exams/{id}/marksheet', 'eSpace\App\Controllers\Teacher\PhysicalAssessmentController@saveScores');

        // Performance reports & marksheets
        Router::get('/performance/subjects', 'eSpace\App\Controllers\Teacher\PerformanceController@listSubjects');
        Router::get('/performance/marksheet/download', 'eSpace\App\Controllers\Teacher\PerformanceController@downloadMarksheet');
        Router::get('/performance/marksheet', 'eSpace\App\Controllers\Teacher\PerformanceController@marksheet');
        // Marksheets by assessment: marks of every learner, one sheet per assessment
        Router::get('/marksheets', 'eSpace\App\Controllers\AssessmentMarksheetController@teacherIndex');
        Router::get('/marksheets/{id}', 'eSpace\App\Controllers\AssessmentMarksheetController@teacherShow');
        Router::get('/performance/students/{studentId}/subjects/{subjectId}', 'eSpace\App\Controllers\Teacher\PerformanceController@studentSubject');
        Router::get('/performance/students/{studentId}', 'eSpace\App\Controllers\Teacher\PerformanceController@studentGeneral');

        // Virtual Lab (create/edit own experiments, copy templates, publish, grade attempts)
        Router::get('/virtual-lab/objects', 'eSpace\App\Controllers\Teacher\VirtualLabController@objects');
        Router::get('/virtual-lab/subjects', 'eSpace\App\Controllers\Teacher\VirtualLabController@subjects');
        Router::get('/virtual-lab/playground/notebook', 'eSpace\App\Controllers\VirtualLab\PlaygroundNotebookController@index');
        Router::post('/virtual-lab/playground/notebook', 'eSpace\App\Controllers\VirtualLab\PlaygroundNotebookController@store');
        Router::delete('/virtual-lab/playground/notebook/{entryId}', 'eSpace\App\Controllers\VirtualLab\PlaygroundNotebookController@destroy');
        Router::get('/virtual-lab/experiments', 'eSpace\App\Controllers\Teacher\VirtualLabController@index');
        Router::post('/virtual-lab/experiments', 'eSpace\App\Controllers\Teacher\VirtualLabController@store');
        Router::post('/virtual-lab/experiments/{id}/copy-template', 'eSpace\App\Controllers\Teacher\VirtualLabController@copyTemplate');
        Router::post('/virtual-lab/experiments/{id}/publish', 'eSpace\App\Controllers\Teacher\VirtualLabController@publish');
        Router::post('/virtual-lab/experiments/{id}/practice/action', 'eSpace\App\Controllers\Teacher\VirtualLabController@practiceAction');
        Router::put('/virtual-lab/experiments/{id}', 'eSpace\App\Controllers\Teacher\VirtualLabController@update');
        Router::delete('/virtual-lab/experiments/{id}', 'eSpace\App\Controllers\Teacher\VirtualLabController@destroy');
        Router::get('/virtual-lab/experiments/{id}', 'eSpace\App\Controllers\Teacher\VirtualLabController@show');
        Router::get('/virtual-lab/assignments/{id}/attempts', 'eSpace\App\Controllers\Teacher\VirtualLabController@attempts');
        Router::get('/virtual-lab/assignments/{id}/preview', 'eSpace\App\Controllers\Teacher\VirtualLabController@previewAssignment');
        Router::get('/virtual-lab/assignments', 'eSpace\App\Controllers\Teacher\VirtualLabController@assignments');
        Router::put('/virtual-lab/attempts/{id}/grade', 'eSpace\App\Controllers\Teacher\VirtualLabController@grade');
        Router::put('/virtual-lab/attempts/{id}/marking-annotations', 'eSpace\App\Controllers\Teacher\VirtualLabController@saveMarkingAnnotation');
        Router::put('/virtual-lab/attempts/{id}/answers/{questionId}/grade', 'eSpace\App\Controllers\Teacher\VirtualLabController@gradeAnswer');
        Router::get('/virtual-lab/attempts/{id}', 'eSpace\App\Controllers\Teacher\VirtualLabController@attemptDetail');
        Router::get('/virtual-lab/students/{studentId}/skills/{skillKey}/evidence', 'eSpace\App\Controllers\Teacher\VirtualLabController@studentSkillEvidence');
        Router::get('/virtual-lab/students/{studentId}/skills', 'eSpace\App\Controllers\Teacher\VirtualLabController@studentSkills');

        // Student View (preview)
        
        // Settings
        Router::get('/settings', 'eSpace\App\Controllers\Teacher\SettingsController@index');
        Router::put('/settings/profile', 'eSpace\App\Controllers\Teacher\SettingsController@updateProfile');
    });

    // HOD routes
    Router::group(['prefix' => '/hod', 'middleware' => ['role:hod']], function () {
        // Cases: a learner's discipline record - report one, see your own (CaseController)
        Router::get('/cases/students', 'eSpace\App\Controllers\CaseController@students');
        Router::get('/cases', 'eSpace\App\Controllers\CaseController@mine');
        Router::post('/cases', 'eSpace\App\Controllers\CaseController@store');

        // Noticeboard (same for every role - see NoticeController)
        Router::get('/notices', 'eSpace\App\Controllers\NoticeController@index');
        Router::get('/notices/options', 'eSpace\App\Controllers\NoticeController@options');
        Router::post('/notices', 'eSpace\App\Controllers\NoticeController@store');
        Router::post('/notices/{id}/read', 'eSpace\App\Controllers\NoticeController@read');
        Router::get('/notices/{id}/readers', 'eSpace\App\Controllers\NoticeController@readers');
        Router::post('/notices/{id}/hidden', 'eSpace\App\Controllers\NoticeController@setHidden');
        Router::delete('/notices/{id}', 'eSpace\App\Controllers\NoticeController@destroy');
        // Dashboard
        Router::get('/mastery-overview', 'eSpace\App\Controllers\HOD\MasteryOverviewController@index');
        Router::get('/term-report', 'eSpace\App\Controllers\HOD\TermReportController@index');
        Router::get('/early-warning', 'eSpace\App\Controllers\Teacher\EarlyWarningController@index');
        // Virtual Lab - the department's experiments, publishing to its classes, practice view
        Router::get('/virtual-lab/experiments', 'eSpace\App\Controllers\HOD\VirtualLabController@experiments');
        Router::get('/virtual-lab/classes', 'eSpace\App\Controllers\HOD\VirtualLabController@classes');
        Router::get('/virtual-lab/terms', 'eSpace\App\Controllers\HOD\VirtualLabController@terms');
        Router::get('/virtual-lab/objects', 'eSpace\App\Controllers\HOD\VirtualLabController@objects');
        Router::post('/virtual-lab/experiments/{id}/publish', 'eSpace\App\Controllers\HOD\VirtualLabController@publish');
        Router::delete('/virtual-lab/assignments/{id}', 'eSpace\App\Controllers\HOD\VirtualLabController@withdrawAssignment');
        Router::get('/virtual-lab/experiments/{id}/attempts', 'eSpace\App\Controllers\HOD\VirtualLabController@experimentAttempts');
        Router::get('/virtual-lab/attempts/{id}', 'eSpace\App\Controllers\HOD\VirtualLabController@attemptDetail');
        Router::get('/virtual-lab/experiments/{id}', 'eSpace\App\Controllers\HOD\VirtualLabController@experimentDetail');
        Router::post('/virtual-lab/experiments/{id}/practice/action', 'eSpace\App\Controllers\HOD\VirtualLabController@practiceAction');
        
        // Department Management
        Router::get('/department/info', 'eSpace\App\Controllers\HOD\DepartmentController@getDepartmentInfo');
        Router::get('/department/stats', 'eSpace\App\Controllers\HOD\DepartmentController@getStats');
        Router::get('/department/teachers', 'eSpace\App\Controllers\HOD\DepartmentController@getTeachers');
        Router::get('/department/subjects', 'eSpace\App\Controllers\HOD\DepartmentController@getSubjects');
        
        // Department Analytics
        Router::get('/analytics', 'eSpace\App\Controllers\HOD\AnalyticsController@index');
        Router::get('/analytics/teachers', 'eSpace\App\Controllers\HOD\AnalyticsController@teachers');
        Router::get('/analytics/assignments', 'eSpace\App\Controllers\HOD\AnalyticsController@assignments');
        Router::get('/analytics/reading', 'eSpace\App\Controllers\HOD\AnalyticsController@reading');
        Router::get('/analytics/performance', 'eSpace\App\Controllers\HOD\AnalyticsController@performance');
        Router::get('/analytics/engagement', 'eSpace\App\Controllers\HOD\AnalyticsController@engagement');
        // ICT Lab - linking an activity's steps to the teacher's eNotes
        Router::get('/ict-lab', 'eSpace\App\Controllers\IctLabController@teacherIndex');
        Router::put('/ict-lab/links', 'eSpace\App\Controllers\IctLabController@saveLink');
        Router::delete('/ict-lab/links/{activity}/{step}', 'eSpace\App\Controllers\IctLabController@deleteLink');
        Router::get('/ict-lab/results', 'eSpace\App\Controllers\IctLabController@results');
        Router::post('/ict-lab/tasks', 'eSpace\App\Controllers\IctLabController@createTask');
        Router::delete('/ict-lab/tasks/{id}', 'eSpace\App\Controllers\IctLabController@deleteTask');

        // Teachers
        // How the department's teachers are using Tusome (the cards on the HOD dashboard)
        Router::get('/teacher-usage', 'eSpace\App\Controllers\HOD\TeacherUsageController@index');
        Router::get('/teacher-performance', 'eSpace\App\Controllers\HOD\TeacherUsageController@performance');
        Router::get('/teachers', 'eSpace\App\Controllers\HOD\TeacherController@index');
        Router::post('/teachers', 'eSpace\App\Controllers\HOD\TeacherController@create');
        Router::get('/teachers/{id}', 'eSpace\App\Controllers\HOD\TeacherController@show');
        Router::put('/teachers/{id}', 'eSpace\App\Controllers\HOD\TeacherController@update');
        Router::put('/teachers/{id}/content-editor', 'eSpace\App\Controllers\HOD\TeacherController@contentEditor');
        Router::delete('/teachers/{id}', 'eSpace\App\Controllers\HOD\TeacherController@delete');
        
        // Students
        Router::get('/students', 'eSpace\App\Controllers\HOD\StudentController@index');
        Router::post('/students', 'eSpace\App\Controllers\HOD\StudentController@create');
        Router::post('/students/deenroll', 'eSpace\App\Controllers\HOD\StudentController@deenroll');
        Router::get('/students/{id}', 'eSpace\App\Controllers\HOD\StudentController@show');
        Router::put('/students/{id}', 'eSpace\App\Controllers\HOD\StudentController@update');
        Router::post('/students/{id}/photo', 'eSpace\App\Controllers\HOD\StudentController@uploadPhoto');

        // eLibrary - department-scoped moderation
        // eLibrary - the teacher's shelves over the department (HOD) or the whole school (admin), with upload
        Router::get('/library', 'eSpace\App\Controllers\SchoolLibraryController@index');
        Router::get('/library/options', 'eSpace\App\Controllers\SchoolLibraryController@options');
        Router::post('/library', 'eSpace\App\Controllers\SchoolLibraryController@create');
        Router::post('/library/bulk-status', 'eSpace\App\Controllers\SchoolLibraryController@bulkStatus');
        Router::post('/library/bulk-download', 'eSpace\App\Controllers\SchoolLibraryController@bulkDownload');
        Router::post('/library/bulk-delete', 'eSpace\App\Controllers\SchoolLibraryController@bulkDelete');
        Router::post('/library/bulk-export', 'eSpace\App\Controllers\SchoolLibraryController@bulkExport');
        Router::get('/library/{id}/readers', 'eSpace\App\Controllers\SchoolLibraryController@readers');
        Router::get('/library/{id}', 'eSpace\App\Controllers\SchoolLibraryController@show');
        Router::put('/library/{id}', 'eSpace\App\Controllers\SchoolLibraryController@update');
        Router::post('/library/{id}/replace-file', 'eSpace\App\Controllers\SchoolLibraryController@replaceFile');
        Router::post('/library/{id}/cover', 'eSpace\App\Controllers\SchoolLibraryController@uploadCover');
        Router::delete('/library/{id}/cover', 'eSpace\App\Controllers\SchoolLibraryController@deleteCover');
        Router::delete('/library/{id}', 'eSpace\App\Controllers\SchoolLibraryController@delete');

        // Videos - department-scoped moderation
        // videos - the teacher's page over the department (HOD) or the whole school (admin), with upload
        Router::get('/videos', 'eSpace\App\Controllers\SchoolVideoController@index');
        Router::get('/videos/options', 'eSpace\App\Controllers\SchoolVideoController@options');
        Router::post('/videos', 'eSpace\App\Controllers\SchoolVideoController@create');
        Router::post('/videos/bulk-status', 'eSpace\App\Controllers\SchoolVideoController@bulkStatus');
        Router::post('/videos/bulk-delete', 'eSpace\App\Controllers\SchoolVideoController@bulkDelete');
        Router::post('/videos/bulk-export', 'eSpace\App\Controllers\SchoolVideoController@bulkExport');
        Router::get('/videos/{id}/viewers', 'eSpace\App\Controllers\SchoolVideoController@viewers');
        Router::get('/videos/{id}', 'eSpace\App\Controllers\SchoolVideoController@show');
        Router::put('/videos/{id}', 'eSpace\App\Controllers\SchoolVideoController@update');
        Router::delete('/videos/{id}', 'eSpace\App\Controllers\SchoolVideoController@delete');

        // Item Bank - department-scoped moderation
        // itembank - the teacher's page over the department (HOD) or the whole school (admin), with upload
        Router::get('/itembank', 'eSpace\App\Controllers\SchoolItemBankController@index');
        Router::get('/itembank/options', 'eSpace\App\Controllers\SchoolItemBankController@options');
        Router::post('/itembank', 'eSpace\App\Controllers\SchoolItemBankController@create');
        Router::post('/itembank/bulk-status', 'eSpace\App\Controllers\SchoolItemBankController@bulkStatus');
        Router::post('/itembank/bulk-delete', 'eSpace\App\Controllers\SchoolItemBankController@bulkDelete');
        Router::post('/itembank/bulk-export', 'eSpace\App\Controllers\SchoolItemBankController@bulkExport');
        Router::post('/itembank/bulk-download', 'eSpace\App\Controllers\SchoolItemBankController@bulkDownload');
        Router::get('/itembank/{id}/readers', 'eSpace\App\Controllers\SchoolItemBankController@readers');
        Router::post('/itembank/{id}/cover', 'eSpace\App\Controllers\SchoolItemBankController@uploadCover');
        Router::delete('/itembank/{id}/cover', 'eSpace\App\Controllers\SchoolItemBankController@deleteCover');
        Router::get('/itembank/{id}', 'eSpace\App\Controllers\SchoolItemBankController@show');
        Router::put('/itembank/{id}', 'eSpace\App\Controllers\SchoolItemBankController@update');
        Router::delete('/itembank/{id}', 'eSpace\App\Controllers\SchoolItemBankController@delete');

        // Live Classes (BigBlueButton) - read-only oversight
        Router::get('/live-classes', 'eSpace\App\Controllers\HOD\LiveClassController@index');
        Router::post('/live-classes/{id}/join', 'eSpace\App\Controllers\HOD\LiveClassController@join');
        Router::get('/live-classes/{id}/attendance', 'eSpace\App\Controllers\HOD\LiveClassController@attendance');
        Router::get('/live-classes/{id}/recordings', 'eSpace\App\Controllers\HOD\LiveClassController@recordings');

        // Chat - read-only monitoring of the department
        // the HOD's own chats (teachers, students and classes of the department)
        Router::get('/chat/contacts', 'eSpace\App\Controllers\HOD\ChatController@contacts');
        Router::get('/chat/conversations', 'eSpace\App\Controllers\HOD\ChatController@conversations');
        Router::get('/chat/unread-count', 'eSpace\App\Controllers\HOD\ChatController@unreadCount');
        Router::get('/chat/conversations/{id}', 'eSpace\App\Controllers\HOD\ChatController@messages');
        Router::post('/chat/conversations', 'eSpace\App\Controllers\HOD\ChatController@createConversation');
        Router::post('/chat/conversations/{id}/send', 'eSpace\App\Controllers\HOD\ChatController@sendMessage');
        Router::post('/chat/conversations/{id}/activity', 'eSpace\App\Controllers\HOD\ChatController@activity');
        Router::post('/chat/conversations/{id}/clear', 'eSpace\App\Controllers\HOD\ChatController@clearChat');
        Router::post('/chat/conversations/{id}/block', 'eSpace\App\Controllers\HOD\ChatController@block');
        Router::post('/chat/clear-all', 'eSpace\App\Controllers\HOD\ChatController@clearAll');

        // Assignments - read-only oversight + "Preview as Student"
        Router::get('/assignments', 'eSpace\App\Controllers\HOD\AssignmentController@index');
        Router::get('/assignments/{id}/preview', 'eSpace\App\Controllers\HOD\AssignmentController@preview');
        Router::get('/assignments/{id}/submissions', 'eSpace\App\Controllers\HOD\AssignmentController@submissions');
        Router::get('/assignments/{id}/submissions/{submissionId}', 'eSpace\App\Controllers\HOD\AssignmentController@submissionDetail');
        Router::post('/assignments/{id}/submissions/{submissionId}/rotate-answer-file', 'eSpace\App\Controllers\HOD\AssignmentController@rotateAnswerFile');

        // Marking: what each of the department's teachers has marked, and what is waiting
        Router::get('/marking', 'eSpace\App\Controllers\HOD\MarkingController@index');
        Router::get('/marking/teachers/{id}', 'eSpace\App\Controllers\HOD\MarkingController@teacher');
        Router::post('/marking/teachers/{id}/remind', 'eSpace\App\Controllers\HOD\MarkingController@remind');
        Router::get('/marking/assignments/{id}/missing', 'eSpace\App\Controllers\HOD\MarkingController@missing');
        Router::get('/marking/assignments/{id}/scripts', 'eSpace\App\Controllers\HOD\MarkingController@scripts');

        // eNotes - read-only oversight, browsable by teacher
        Router::get('/enotes', 'eSpace\App\Controllers\HOD\ENoteController@index');
        Router::post('/enotes/bulk-export', 'eSpace\App\Controllers\HOD\ENoteController@bulkExport');
        Router::get('/enotes/{id}', 'eSpace\App\Controllers\HOD\ENoteController@show');
        Router::get('/simulations/play/{pid}', 'eSpace\App\Controllers\SimulationPlayerController@hod');

        // Report Cards (CBC assessment report - read-only, department-scoped)
        Router::get('/report-cards/access', 'eSpace\App\Controllers\HOD\ReportCardController@access');
        Router::get('/report-cards/learners', 'eSpace\App\Controllers\HOD\ReportCardController@learners');
        Router::get('/report-cards/terms', 'eSpace\App\Controllers\HOD\ReportCardController@listTerms');
        Router::get('/report-cards/students', 'eSpace\App\Controllers\HOD\ReportCardController@listStudents');
        Router::get('/report-cards/{studentId}/{termId}', 'eSpace\App\Controllers\HOD\ReportCardController@show');

        // Physical (offline) exams (department-scoped)
        Router::get('/physical-exams', 'eSpace\App\Controllers\HOD\PhysicalAssessmentController@index');
        Router::get('/physical-exams/combined', 'eSpace\App\Controllers\HOD\PhysicalAssessmentController@combined');
        Router::post('/physical-exams', 'eSpace\App\Controllers\HOD\PhysicalAssessmentController@create');
        Router::put('/physical-exams/{id}', 'eSpace\App\Controllers\HOD\PhysicalAssessmentController@update');
        Router::delete('/physical-exams/{id}', 'eSpace\App\Controllers\HOD\PhysicalAssessmentController@delete');
        Router::get('/physical-exams/{id}/marksheet', 'eSpace\App\Controllers\HOD\PhysicalAssessmentController@getMarksheet');
        Router::put('/physical-exams/{id}/marksheet', 'eSpace\App\Controllers\HOD\PhysicalAssessmentController@saveScores');

        // Performance reports & marksheets (department-scoped)
        Router::get('/performance/classes', 'eSpace\App\Controllers\HOD\PerformanceController@listClasses');
        Router::get('/performance/subjects', 'eSpace\App\Controllers\HOD\PerformanceController@listSubjects');
        Router::get('/performance/marksheet/download', 'eSpace\App\Controllers\HOD\PerformanceController@downloadMarksheet');
        Router::get('/performance/marksheet', 'eSpace\App\Controllers\HOD\PerformanceController@marksheet');
        // Marksheets by assessment: marks of every learner, one sheet per assessment
        Router::get('/marksheets', 'eSpace\App\Controllers\AssessmentMarksheetController@hodIndex');
        Router::get('/marksheets/{id}', 'eSpace\App\Controllers\AssessmentMarksheetController@hodShow');
        Router::get('/performance/students/{studentId}/subjects/{subjectId}', 'eSpace\App\Controllers\HOD\PerformanceController@studentSubject');
        Router::get('/performance/students/{studentId}', 'eSpace\App\Controllers\HOD\PerformanceController@studentGeneral');

        // Global search (shared eSpace\App\Controllers\SearchController - see notes there)
        Router::get('/search', 'eSpace\App\Controllers\SearchController@index');
        Router::get('/search/suggestions', 'eSpace\App\Controllers\SearchController@suggestions');
    });

    // A HOD assigned from an existing teacher account ("Assign Teacher as HOD") reaches the real
    // /teacher/* routes below directly with their linked teacher_id - see
    // Controller::hasRole()/AuthService::createSession for the dual-role bridge. No separate
    // /hod/teacher/* route group is needed.

    // Admin routes
    Router::group(['prefix' => '/admin', 'middleware' => ['role:admin,super_admin']], function () {
        // "Log in as" any student, teacher or HOD (ImpersonationController)
        Router::post('/impersonate', 'eSpace\App\Controllers\ImpersonationController@start');
        // Cases recorded by the super admin (CaseController checks the role)
        Router::get('/cases/students', 'eSpace\App\Controllers\CaseController@students');
        Router::get('/cases', 'eSpace\App\Controllers\CaseController@mine');
        Router::post('/cases', 'eSpace\App\Controllers\CaseController@store');

        // Exam dates (student countdown and revision plan)
        Router::get('/exam-dates', 'eSpace\App\Controllers\Admin\ExamDateController@index');
        Router::post('/exam-dates', 'eSpace\App\Controllers\Admin\ExamDateController@store');
        Router::delete('/exam-dates/{id}', 'eSpace\App\Controllers\Admin\ExamDateController@destroy');
        // Noticeboard (same for every role - see NoticeController)
        Router::get('/notices', 'eSpace\App\Controllers\NoticeController@index');
        Router::get('/notices/options', 'eSpace\App\Controllers\NoticeController@options');
        Router::post('/notices', 'eSpace\App\Controllers\NoticeController@store');
        Router::post('/notices/{id}/read', 'eSpace\App\Controllers\NoticeController@read');
        Router::get('/notices/{id}/readers', 'eSpace\App\Controllers\NoticeController@readers');
        Router::post('/notices/{id}/hidden', 'eSpace\App\Controllers\NoticeController@setHidden');
        Router::delete('/notices/{id}', 'eSpace\App\Controllers\NoticeController@destroy');
        // Demo requests from the landing page
        Router::get('/demo-requests', 'eSpace\App\Controllers\DemoRequestController@index');
        Router::put('/demo-requests/{id}', 'eSpace\App\Controllers\DemoRequestController@update');
        Router::post('/demo-requests/{id}/demo-link', 'eSpace\App\Controllers\DemoRequestController@sendLink');
        // Privacy reports from the Privacy page (super admins only)
        Router::get('/privacy-reports', 'eSpace\App\Controllers\PrivacyReportController@index');
        Router::put('/privacy-reports/{id}', 'eSpace\App\Controllers\PrivacyReportController@update');
        // Anonymous feedback, added up (super admins only)
        Router::get('/feedback', 'eSpace\App\Controllers\FeedbackController@analysis');
        // Parent links and the weekly parent digest
        Router::get('/parent-links', 'eSpace\App\Controllers\Admin\ParentLinkController@index');
        Router::get('/parent-links/students', 'eSpace\App\Controllers\Admin\ParentLinkController@students');
        Router::post('/parent-links/import', 'eSpace\App\Controllers\Admin\ParentLinkController@import');
        Router::post('/parent-links/whatsapp', 'eSpace\App\Controllers\Admin\ParentLinkController@whatsapp');
        Router::post('/parent-links/send', 'eSpace\App\Controllers\Admin\ParentLinkController@send');
        Router::post('/parent-links', 'eSpace\App\Controllers\Admin\ParentLinkController@store');
        Router::put('/parent-links/{id}', 'eSpace\App\Controllers\Admin\ParentLinkController@update');
        Router::delete('/parent-links/{id}', 'eSpace\App\Controllers\Admin\ParentLinkController@destroy');
        // Dashboard
        Router::get('/mastery-overview', 'eSpace\App\Controllers\Admin\MasteryOverviewController@index');
        Router::get('/staff-activity', 'eSpace\App\Controllers\Admin\StaffActivityController@index');
        Router::get('/student-sign-ins', 'eSpace\App\Controllers\Admin\StaffActivityController@students');
        Router::get('/student-activity/{id}', 'eSpace\App\Controllers\Admin\StaffActivityController@student');
        Router::get('/sign-in-insights', 'eSpace\App\Controllers\Admin\SignInInsightsController@index');
        Router::get('/setup-checklist', 'eSpace\App\Controllers\Admin\SetupChecklistController@index');

        // Live Classes (BigBlueButton) - school-wide oversight + moderation
        Router::get('/live-classes', 'eSpace\App\Controllers\Admin\LiveClassController@index');
        Router::get('/live-classes/server-status', 'eSpace\App\Controllers\Admin\LiveClassController@serverStatus');
        Router::post('/live-classes/{id}/join', 'eSpace\App\Controllers\Admin\LiveClassController@join');
        Router::post('/live-classes/{id}/end', 'eSpace\App\Controllers\Admin\LiveClassController@end');
        Router::post('/live-classes/{id}/cancel', 'eSpace\App\Controllers\Admin\LiveClassController@cancel');
        Router::get('/live-classes/{id}/attendance', 'eSpace\App\Controllers\Admin\LiveClassController@attendance');
        Router::get('/live-classes/{id}/recordings', 'eSpace\App\Controllers\Admin\LiveClassController@recordings');
        Router::put('/live-classes/recordings/{recordingId}/publish', 'eSpace\App\Controllers\Admin\LiveClassController@publishRecording');
        Router::delete('/live-classes/recordings/{recordingId}', 'eSpace\App\Controllers\Admin\LiveClassController@deleteRecording');

        // Voice calls: who called whom, when and for how long
        Router::get('/calls', 'eSpace\App\Controllers\CallController@log');
        Router::get('/calls/{id}/recording', 'eSpace\App\Controllers\CallController@listen');
        Router::delete('/calls/{id}/recording', 'eSpace\App\Controllers\CallController@deleteRecording');
        // Chat - read-only, school-wide monitoring
        Router::get('/chat/conversations', 'eSpace\App\Controllers\Admin\ChatController@conversations');
        Router::get('/chat/conversations/{id}', 'eSpace\App\Controllers\Admin\ChatController@messages');
        // the super admin's own messages (students and teachers write to them)
        Router::get('/chat/inbox/contacts', 'eSpace\App\Controllers\Admin\ChatInboxController@contacts');
        Router::post('/chat/inbox/conversations', 'eSpace\App\Controllers\Admin\ChatInboxController@createConversation');
        Router::get('/chat/inbox/conversations', 'eSpace\App\Controllers\Admin\ChatInboxController@conversations');
        Router::get('/chat/inbox/unread-count', 'eSpace\App\Controllers\Admin\ChatInboxController@unreadCount');
        Router::get('/chat/inbox/conversations/{id}', 'eSpace\App\Controllers\Admin\ChatInboxController@messages');
        Router::post('/chat/inbox/conversations/{id}/send', 'eSpace\App\Controllers\Admin\ChatInboxController@sendMessage');
        Router::post('/chat/inbox/conversations/{id}/activity', 'eSpace\App\Controllers\Admin\ChatInboxController@activity');
        Router::post('/chat/inbox/conversations/{id}/clear', 'eSpace\App\Controllers\Admin\ChatInboxController@clearChat');
        Router::post('/chat/inbox/clear-all', 'eSpace\App\Controllers\Admin\ChatInboxController@clearAll');
        Router::get('/chat/inbox/login-help', 'eSpace\App\Controllers\Admin\ChatInboxController@loginHelp');
        Router::post('/chat/inbox/login-help/{id}/done', 'eSpace\App\Controllers\Admin\ChatInboxController@loginHelpDone');
        Router::post('/chat/inbox/login-help/{id}/chat', 'eSpace\App\Controllers\Admin\ChatInboxController@loginHelpChat');

        // Supervision - every department and teacher: work set, marking, hand-in, reminders
        Router::get('/supervision', 'eSpace\App\Controllers\Admin\SupervisionController@index');
        Router::get('/supervision/report', 'eSpace\App\Controllers\Admin\SupervisionController@report');
        Router::get('/supervision/teachers/{id}', 'eSpace\App\Controllers\Admin\SupervisionController@teacher');
        Router::post('/supervision/teachers/{id}/remind', 'eSpace\App\Controllers\Admin\SupervisionController@remind');
        Router::get('/supervision/assignments/{id}/missing', 'eSpace\App\Controllers\Admin\SupervisionController@missing');
        Router::get('/supervision/assignments/{id}/scripts', 'eSpace\App\Controllers\Admin\SupervisionController@scripts');

        // Assignments - read-only, school-wide oversight + "Preview as Student"
        Router::get('/assignments', 'eSpace\App\Controllers\Admin\AssignmentController@index');
        Router::get('/assignments/{id}/preview', 'eSpace\App\Controllers\Admin\AssignmentController@preview');
        Router::get('/assignments/{id}/submissions', 'eSpace\App\Controllers\Admin\AssignmentController@submissions');
        Router::get('/assignments/{id}/submissions/{submissionId}', 'eSpace\App\Controllers\Admin\AssignmentController@submissionDetail');
        Router::post('/assignments/{id}/submissions/{submissionId}/rotate-answer-file', 'eSpace\App\Controllers\Admin\AssignmentController@rotateAnswerFile');
        Router::post('/assignments/{id}/submissions/{submissionId}/return', 'eSpace\App\Controllers\Admin\AssignmentController@returnScript');
        Router::delete('/assignments/{id}', 'eSpace\App\Controllers\Admin\AssignmentController@delete');
        Router::post('/assignments/{id}/publish', 'eSpace\App\Controllers\Admin\AssignmentController@publish');
        Router::post('/assignments/{id}/unpublish', 'eSpace\App\Controllers\Admin\AssignmentController@unpublish');
        Router::get('/assignments/{id}/monitor', 'eSpace\App\Controllers\Admin\AssignmentController@monitor');
        Router::put('/assignments/{id}', 'eSpace\App\Controllers\Admin\AssignmentController@update');

        // Users
        Router::get('/users', 'eSpace\App\Controllers\Admin\UserController@index');
        Router::post('/users', 'eSpace\App\Controllers\Admin\UserController@create');
        Router::get('/users/{id}', 'eSpace\App\Controllers\Admin\UserController@show');
        Router::put('/users/{id}', 'eSpace\App\Controllers\Admin\UserController@update');
        Router::delete('/users/{id}', 'eSpace\App\Controllers\Admin\UserController@delete');
        Router::put('/users/{id}/suspend', 'eSpace\App\Controllers\Admin\UserController@suspend');
        Router::put('/users/{id}/restore', 'eSpace\App\Controllers\Admin\UserController@restore');
        
        // Students
        Router::get('/students', 'eSpace\App\Controllers\Admin\StudentController@index');
        Router::get('/students/enrolled', 'eSpace\App\Controllers\Admin\StudentController@enrolled');
        Router::get('/students/enrolled-by-class', 'eSpace\App\Controllers\Admin\StudentController@enrolledByClass');
        Router::get('/students/analytics', 'eSpace\App\Controllers\Admin\StudentController@analytics');
        Router::post('/students', 'eSpace\App\Controllers\Admin\StudentController@create');
        // Import learners from a spreadsheet (preview, then confirm)
        Router::get('/students/import/options', 'eSpace\App\Controllers\Admin\StudentImportController@options');
        Router::post('/students/import', 'eSpace\App\Controllers\Admin\StudentImportController@import');
        Router::post('/students/enroll', 'eSpace\App\Controllers\Admin\StudentController@enroll');
        // Bulk subject enrolment from a spreadsheet (a sheet of names per subject)
        Router::get('/bulk-enrol/options', 'eSpace\App\Controllers\Admin\BulkEnrolController@options');
        Router::post('/bulk-enrol/match', 'eSpace\App\Controllers\Admin\BulkEnrolController@match');
        Router::post('/bulk-enrol/commit', 'eSpace\App\Controllers\Admin\BulkEnrolController@commit');
        // Super admin: bring students in line with SMIS (new, moved, left)
        Router::get('/students/smis-sync', 'eSpace\App\Controllers\Admin\SmisSyncController@status');
        Router::post('/students/smis-sync', 'eSpace\App\Controllers\Admin\SmisSyncController@run');
        Router::post('/students/enroll-all-departments', 'eSpace\App\Controllers\Admin\StudentController@enrollAllDepartments');
        Router::post('/students/deenroll', 'eSpace\App\Controllers\Admin\StudentController@deenroll');
        Router::post('/students/deenroll-single', 'eSpace\App\Controllers\Admin\StudentController@deenrollSingle');
        Router::post('/students/bulk-update', 'eSpace\App\Controllers\Admin\StudentController@bulkUpdate');
        Router::post('/students/bulk-delete', 'eSpace\App\Controllers\Admin\StudentController@bulkDelete');
        Router::post('/students/bulk-export', 'eSpace\App\Controllers\Admin\StudentController@bulkExport');
        Router::post('/students/{id}/regenerate-password', 'eSpace\App\Controllers\Admin\StudentController@regeneratePassword');
        // Login slips to print, for a class or one student
        Router::get('/login-slips', 'eSpace\App\Controllers\LoginSlipController@index');
        Router::get('/students/{id}', 'eSpace\App\Controllers\Admin\StudentController@show');
        Router::put('/students/{id}', 'eSpace\App\Controllers\Admin\StudentController@update');
        Router::delete('/students/{id}', 'eSpace\App\Controllers\Admin\StudentController@delete');
        
        // Videos
        // videos - the teacher's page over the department (HOD) or the whole school (admin), with upload
        Router::get('/videos', 'eSpace\App\Controllers\SchoolVideoController@index');
        Router::get('/videos/options', 'eSpace\App\Controllers\SchoolVideoController@options');
        Router::post('/videos', 'eSpace\App\Controllers\SchoolVideoController@create');
        Router::post('/videos/bulk-status', 'eSpace\App\Controllers\SchoolVideoController@bulkStatus');
        Router::post('/videos/bulk-delete', 'eSpace\App\Controllers\SchoolVideoController@bulkDelete');
        Router::post('/videos/bulk-export', 'eSpace\App\Controllers\SchoolVideoController@bulkExport');
        Router::get('/videos/{id}/viewers', 'eSpace\App\Controllers\SchoolVideoController@viewers');
        Router::get('/videos/{id}', 'eSpace\App\Controllers\SchoolVideoController@show');
        Router::put('/videos/{id}', 'eSpace\App\Controllers\SchoolVideoController@update');
        Router::delete('/videos/{id}', 'eSpace\App\Controllers\SchoolVideoController@delete');

        // Library
        // eLibrary - the teacher's shelves over the department (HOD) or the whole school (admin), with upload
        Router::get('/library', 'eSpace\App\Controllers\SchoolLibraryController@index');
        Router::get('/library/options', 'eSpace\App\Controllers\SchoolLibraryController@options');
        Router::post('/library', 'eSpace\App\Controllers\SchoolLibraryController@create');
        Router::post('/library/bulk-status', 'eSpace\App\Controllers\SchoolLibraryController@bulkStatus');
        Router::post('/library/bulk-download', 'eSpace\App\Controllers\SchoolLibraryController@bulkDownload');
        Router::post('/library/bulk-delete', 'eSpace\App\Controllers\SchoolLibraryController@bulkDelete');
        Router::post('/library/bulk-export', 'eSpace\App\Controllers\SchoolLibraryController@bulkExport');
        Router::get('/library/{id}/readers', 'eSpace\App\Controllers\SchoolLibraryController@readers');
        Router::get('/library/{id}', 'eSpace\App\Controllers\SchoolLibraryController@show');
        Router::put('/library/{id}', 'eSpace\App\Controllers\SchoolLibraryController@update');
        Router::post('/library/{id}/replace-file', 'eSpace\App\Controllers\SchoolLibraryController@replaceFile');
        Router::post('/library/{id}/cover', 'eSpace\App\Controllers\SchoolLibraryController@uploadCover');
        Router::delete('/library/{id}/cover', 'eSpace\App\Controllers\SchoolLibraryController@deleteCover');
        Router::delete('/library/{id}', 'eSpace\App\Controllers\SchoolLibraryController@delete');

        // Item Bank
        // itembank - the teacher's page over the department (HOD) or the whole school (admin), with upload
        Router::get('/itembank', 'eSpace\App\Controllers\SchoolItemBankController@index');
        Router::get('/itembank/options', 'eSpace\App\Controllers\SchoolItemBankController@options');
        Router::post('/itembank', 'eSpace\App\Controllers\SchoolItemBankController@create');
        Router::post('/itembank/bulk-status', 'eSpace\App\Controllers\SchoolItemBankController@bulkStatus');
        Router::post('/itembank/bulk-delete', 'eSpace\App\Controllers\SchoolItemBankController@bulkDelete');
        Router::post('/itembank/bulk-export', 'eSpace\App\Controllers\SchoolItemBankController@bulkExport');
        Router::post('/itembank/bulk-download', 'eSpace\App\Controllers\SchoolItemBankController@bulkDownload');
        Router::get('/itembank/{id}/readers', 'eSpace\App\Controllers\SchoolItemBankController@readers');
        Router::post('/itembank/{id}/cover', 'eSpace\App\Controllers\SchoolItemBankController@uploadCover');
        Router::delete('/itembank/{id}/cover', 'eSpace\App\Controllers\SchoolItemBankController@deleteCover');
        Router::get('/itembank/{id}', 'eSpace\App\Controllers\SchoolItemBankController@show');
        Router::put('/itembank/{id}', 'eSpace\App\Controllers\SchoolItemBankController@update');
        Router::delete('/itembank/{id}', 'eSpace\App\Controllers\SchoolItemBankController@delete');

        // Student Promotion
        Router::get('/promotion/students', 'eSpace\App\Controllers\Admin\PromotionController@students');
        Router::post('/promotion/preview', 'eSpace\App\Controllers\Admin\PromotionController@preview');
        Router::post('/promotion/promote', 'eSpace\App\Controllers\Admin\PromotionController@promote');
        Router::get('/promotion/history', 'eSpace\App\Controllers\Admin\PromotionController@history');
        Router::get('/promotion/school', 'eSpace\App\Controllers\Admin\PromotionController@schoolPreview');
        Router::post('/promotion/school', 'eSpace\App\Controllers\Admin\PromotionController@promoteSchool');
        Router::get('/promotion/grayed', 'eSpace\App\Controllers\Admin\PromotionController@grayed');
        Router::post('/promotion/assign', 'eSpace\App\Controllers\Admin\PromotionController@assign');
        Router::post('/promotion/left', 'eSpace\App\Controllers\Admin\PromotionController@markLeft');

        // School data checks (reports, term setup, accounts, marks changed after release)
        Router::get('/checks', 'eSpace\App\Controllers\Admin\DataChecksController@index');

        // eNotes
        Router::get('/enotes', 'eSpace\App\Controllers\Admin\ENoteController@index');
        Router::get('/enotes/{id}', 'eSpace\App\Controllers\Admin\ENoteController@show');
        Router::get('/simulations/play/{pid}', 'eSpace\App\Controllers\SimulationPlayerController@admin');
        Router::get('/simulations/meta', 'eSpace\App\Controllers\Admin\SimulationController@meta');
        // the Studio for admins (the same as teachers', with the whole school in reach)
        Router::get('/simulations/studio', 'eSpace\App\Controllers\Teacher\SimulationController@index');
        Router::post('/simulations/upload-image', 'eSpace\App\Controllers\Teacher\ENoteImageController@upload');
        Router::post('/simulations', 'eSpace\App\Controllers\Teacher\SimulationController@store');
        Router::get('/simulations/picker', 'eSpace\App\Controllers\Teacher\SimulationController@picker');
        Router::get('/simulations/subjects', 'eSpace\App\Controllers\Teacher\SimulationController@subjects');
        Router::get('/simulations/enotes', 'eSpace\App\Controllers\Teacher\SimulationController@enotes');
        Router::get('/simulations/enotes/{topicId}/pages', 'eSpace\App\Controllers\Teacher\SimulationController@enotePages');
        Router::get('/simulations/pages/{pageId}', 'eSpace\App\Controllers\Teacher\SimulationController@pagePlacements');
        Router::post('/simulations/placements/update-version', 'eSpace\App\Controllers\Teacher\SimulationController@updateVersions');
        Router::put('/simulations/placements/{pid}', 'eSpace\App\Controllers\Teacher\SimulationController@updatePlacement');
        Router::post('/simulations/placements/{pid}/move', 'eSpace\App\Controllers\Teacher\SimulationController@movePlacement');
        Router::delete('/simulations/placements/{pid}', 'eSpace\App\Controllers\Teacher\SimulationController@deletePlacement');
        Router::get('/simulations/{id}/edit', 'eSpace\App\Controllers\Teacher\SimulationController@show');
        Router::put('/simulations/{id}', 'eSpace\App\Controllers\Teacher\SimulationController@update');
        Router::delete('/simulations/{id}', 'eSpace\App\Controllers\Teacher\SimulationController@destroy');
        Router::post('/simulations/{id}/duplicate', 'eSpace\App\Controllers\Teacher\SimulationController@duplicate');
        Router::post('/simulations/{id}/publish', 'eSpace\App\Controllers\Teacher\SimulationController@publish');
        Router::get('/simulations/{id}/versions/{vid}', 'eSpace\App\Controllers\Teacher\SimulationController@version');
        Router::post('/simulations/{id}/versions/{vid}/restore', 'eSpace\App\Controllers\Teacher\SimulationController@restore');
        Router::get('/simulations/{id}/placements', 'eSpace\App\Controllers\Teacher\SimulationController@placements');
        Router::post('/simulations/{id}/placements', 'eSpace\App\Controllers\Teacher\SimulationController@addPlacement');
        Router::get('/simulations', 'eSpace\App\Controllers\Admin\SimulationController@index');
        Router::get('/simulations/{id}', 'eSpace\App\Controllers\Admin\SimulationController@show');
        Router::put('/enotes/{id}', 'eSpace\App\Controllers\Admin\ENoteController@update');
        Router::get('/enotes/{id}/readers', 'eSpace\App\Controllers\Admin\ENoteController@readers');
        Router::put('/enotes/{id}/class', 'eSpace\App\Controllers\Admin\ENoteController@assignClass');
        Router::delete('/enotes/{id}', 'eSpace\App\Controllers\Admin\ENoteController@delete');
        
        // Teachers
        Router::get('/teachers', 'eSpace\App\Controllers\Admin\TeacherController@index');
        Router::post('/teachers', 'eSpace\App\Controllers\Admin\TeacherController@create');
        Router::post('/teachers/import', 'eSpace\App\Controllers\Admin\TeacherController@import');
        Router::post('/teachers/bulk-status', 'eSpace\App\Controllers\Admin\TeacherController@bulkStatus');
        Router::post('/teachers/bulk-delete', 'eSpace\App\Controllers\Admin\TeacherController@bulkDelete');
        Router::get('/teachers/removed', 'eSpace\App\Controllers\Admin\TeacherController@removed');
        Router::post('/teachers/removed/{id}/restore', 'eSpace\App\Controllers\Admin\TeacherController@restoreRemoved');
        Router::get('/teachers/{id}/removal-preview', 'eSpace\App\Controllers\Admin\TeacherController@removalPreview');
        Router::post('/teachers/bulk-assign-department', 'eSpace\App\Controllers\Admin\TeacherController@bulkAssignDepartment');
        Router::post('/teachers/bulk-export', 'eSpace\App\Controllers\Admin\TeacherController@bulkExport');
        Router::get('/teachers/{id}', 'eSpace\App\Controllers\Admin\TeacherController@show');
        Router::put('/teachers/{id}', 'eSpace\App\Controllers\Admin\TeacherController@update');
        Router::delete('/teachers/{id}', 'eSpace\App\Controllers\Admin\TeacherController@delete');
        Router::put('/teachers/{id}/suspend', 'eSpace\App\Controllers\Admin\TeacherController@suspend');
        Router::put('/teachers/{id}/restore', 'eSpace\App\Controllers\Admin\TeacherController@restore');
        Router::post('/teachers/{id}/reset-password', 'eSpace\App\Controllers\Admin\TeacherController@resetPassword');
        Router::put('/teachers/{id}/department', 'eSpace\App\Controllers\Admin\TeacherController@assignDepartment');
        Router::put('/teachers/{id}/departments', 'eSpace\App\Controllers\Admin\TeacherController@assignDepartments');
        Router::put('/teachers/{id}/subjects', 'eSpace\App\Controllers\Admin\TeacherController@assignSubjects');
        Router::put('/teachers/{id}/classes', 'eSpace\App\Controllers\Admin\TeacherController@assignClasses');
        Router::get('/teachers/{id}/teaching-assignments', 'eSpace\App\Controllers\Admin\TeacherController@getTeachingAssignments');
        Router::put('/teachers/{id}/teaching-assignments', 'eSpace\App\Controllers\Admin\TeacherController@assignTeachingAssignments');
        Router::delete('/teachers/{id}/teaching-assignments/{assignmentId}', 'eSpace\App\Controllers\Admin\TeacherController@removeTeachingAssignment');

        // HODs
        Router::get('/hods', 'eSpace\App\Controllers\Admin\HODController@index');
        Router::post('/hods', 'eSpace\App\Controllers\Admin\HODController@create');
        Router::post('/hods/assign-teacher', 'eSpace\App\Controllers\Admin\HODController@assignTeacher');
        Router::get('/hods/available-teachers', 'eSpace\App\Controllers\Admin\HODController@availableTeachers');
        Router::post('/hods/{id}/deassign', 'eSpace\App\Controllers\Admin\HODController@deassign');
        Router::get('/hods/{id}', 'eSpace\App\Controllers\Admin\HODController@show');
        Router::put('/hods/{id}', 'eSpace\App\Controllers\Admin\HODController@update');
        Router::delete('/hods/{id}', 'eSpace\App\Controllers\Admin\HODController@delete');
        
        // Departments
        Router::get('/departments', 'eSpace\App\Controllers\Admin\DepartmentController@index');
        Router::post('/departments', 'eSpace\App\Controllers\Admin\DepartmentController@store');
        Router::put('/departments/{id}', 'eSpace\App\Controllers\Admin\DepartmentController@update');
        Router::delete('/departments/{id}', 'eSpace\App\Controllers\Admin\DepartmentController@destroy');
        
        // Subjects
        Router::get('/subjects', 'eSpace\App\Controllers\Admin\SubjectController@index');
        Router::post('/subjects', 'eSpace\App\Controllers\Admin\SubjectController@store');
        Router::put('/subjects/{id}', 'eSpace\App\Controllers\Admin\SubjectController@update');
        Router::delete('/subjects/{id}', 'eSpace\App\Controllers\Admin\SubjectController@destroy');
        
        // Classes
        Router::get('/classes', 'eSpace\App\Controllers\Admin\ClassController@index');
        Router::post('/classes', 'eSpace\App\Controllers\Admin\ClassController@store');
        Router::put('/classes/{id}', 'eSpace\App\Controllers\Admin\ClassController@update');
        Router::delete('/classes/{id}', 'eSpace\App\Controllers\Admin\ClassController@destroy');
        
        // Academic Years
        Router::get('/academic-years', 'eSpace\App\Controllers\Admin\AcademicYearController@index');
        Router::post('/academic-years', 'eSpace\App\Controllers\Admin\AcademicYearController@store');
        Router::put('/academic-years/{id}', 'eSpace\App\Controllers\Admin\AcademicYearController@update');
        Router::delete('/academic-years/{id}', 'eSpace\App\Controllers\Admin\AcademicYearController@destroy');
        Router::get('/academic-years/{id}/terms', 'eSpace\App\Controllers\Admin\AcademicYearController@terms');
        
        // Terms
        Router::get('/terms/auto-switch', 'eSpace\App\Controllers\Admin\TermController@autoSwitch');
        Router::put('/terms/auto-switch', 'eSpace\App\Controllers\Admin\TermController@setAutoSwitch');
        Router::get('/end-of-term', 'eSpace\App\Controllers\Admin\EndOfTermController@index');
        Router::get('/terms', 'eSpace\App\Controllers\Admin\TermController@index');
        Router::post('/terms', 'eSpace\App\Controllers\Admin\TermController@store');
        Router::put('/terms/{id}', 'eSpace\App\Controllers\Admin\TermController@update');
        Router::delete('/terms/{id}', 'eSpace\App\Controllers\Admin\TermController@destroy');

        // eNotes Curriculum Setup
        Router::get('/enotes-curriculum/meta', 'eSpace\App\Controllers\Admin\ENoteCurriculumController@meta');
        Router::get('/enotes-curriculum', 'eSpace\App\Controllers\Admin\ENoteCurriculumController@index');
        Router::post('/enotes-curriculum', 'eSpace\App\Controllers\Admin\ENoteCurriculumController@store');
        Router::get('/enotes-curriculum/{id}', 'eSpace\App\Controllers\Admin\ENoteCurriculumController@show');
        Router::put('/enotes-curriculum/{id}', 'eSpace\App\Controllers\Admin\ENoteCurriculumController@update');
        Router::delete('/enotes-curriculum/{id}', 'eSpace\App\Controllers\Admin\ENoteCurriculumController@destroy');

        // Constructs (EOC definition layer - department + subject + level + AO, grouping curriculum topics)
        Router::get('/constructs/meta', 'eSpace\App\Controllers\Admin\ConstructController@meta');
        Router::get('/constructs/topics', 'eSpace\App\Controllers\Admin\ConstructController@topicsFor');
        Router::get('/constructs', 'eSpace\App\Controllers\Admin\ConstructController@index');
        Router::post('/constructs', 'eSpace\App\Controllers\Admin\ConstructController@store');
        Router::get('/constructs/{id}', 'eSpace\App\Controllers\Admin\ConstructController@show');
        Router::put('/constructs/{id}', 'eSpace\App\Controllers\Admin\ConstructController@update');
        Router::delete('/constructs/{id}', 'eSpace\App\Controllers\Admin\ConstructController@destroy');

        // Settings
        Router::get('/settings', 'eSpace\App\Controllers\Admin\SettingsController@index');
        Router::put('/settings', 'eSpace\App\Controllers\Admin\SettingsController@update');
        Router::post('/settings/logo', 'eSpace\App\Controllers\Admin\SettingsController@uploadLogo');

        // Report Cards
        Router::get('/report-cards/terms', 'eSpace\App\Controllers\Admin\ReportCardController@listTerms');
        Router::get('/report-cards/students', 'eSpace\App\Controllers\Admin\ReportCardController@listStudents');
        Router::get('/report-cards/readiness', 'eSpace\App\Controllers\Admin\ReportCardController@readiness');
        Router::get('/report-cards/visibility', 'eSpace\App\Controllers\Admin\ReportCardController@visibility');
        Router::put('/report-cards/visibility', 'eSpace\App\Controllers\Admin\ReportCardController@updateVisibility');
        Router::post('/report-cards/{studentId}/{termId}/generate', 'eSpace\App\Controllers\Admin\ReportCardController@generate');
        Router::get('/report-cards/{studentId}/{termId}', 'eSpace\App\Controllers\Admin\ReportCardController@show');
        Router::put('/report-cards/{studentId}/{termId}/head-teacher-comment', 'eSpace\App\Controllers\Admin\ReportCardController@updateHeadTeacherComment');

        // Physical (offline) exams
        Router::get('/physical-exams', 'eSpace\App\Controllers\Admin\PhysicalAssessmentController@index');
        Router::get('/physical-exams/combined', 'eSpace\App\Controllers\Admin\PhysicalAssessmentController@combined');
        Router::post('/physical-exams', 'eSpace\App\Controllers\Admin\PhysicalAssessmentController@create');
        Router::put('/physical-exams/{id}', 'eSpace\App\Controllers\Admin\PhysicalAssessmentController@update');
        Router::delete('/physical-exams/{id}', 'eSpace\App\Controllers\Admin\PhysicalAssessmentController@delete');
        Router::get('/physical-exams/{id}/marksheet', 'eSpace\App\Controllers\Admin\PhysicalAssessmentController@getMarksheet');
        Router::put('/physical-exams/{id}/marksheet', 'eSpace\App\Controllers\Admin\PhysicalAssessmentController@saveScores');

        // Student profile photo (admin can set/change any student's photo)
        Router::post('/students/{id}/photo', 'eSpace\App\Controllers\Admin\StudentController@uploadPhoto');
        // Removing anyone's profile photo (super admin only - checked in the controller)
        Router::delete('/profile-photo/{type}/{id}', 'eSpace\App\Controllers\Admin\ProfilePhotoController@remove');

        // Competency Reports (LOA/AOI/EOC) - one student, one term, three reports
        Router::get('/reports/students', 'eSpace\App\Controllers\Admin\ReportCardController@listCompetencyStudents');
        Router::get('/reports/find-learners', 'eSpace\App\Controllers\Admin\ReportCardController@findLearners');
        Router::get('/reports/students/{studentId}/marks', 'eSpace\App\Controllers\Admin\ReportCardController@marks');
        Router::get('/report-releases', 'eSpace\App\Controllers\Admin\ReportCardController@releases');
        Router::post('/report-releases', 'eSpace\App\Controllers\Admin\ReportCardController@release');
        Router::delete('/report-releases/{id}', 'eSpace\App\Controllers\Admin\ReportCardController@withdrawRelease');
        Router::get('/reports/students/{studentId}/terms/{termId}/categories/{category}', 'eSpace\App\Controllers\Admin\ReportCardController@competencyDetail');
        Router::get('/reports/students/{studentId}/terms/{termId}', 'eSpace\App\Controllers\Admin\ReportCardController@competencyOverview');

        // Performance reports & marksheets (unrestricted - admin can see every subject/class)
        Router::get('/performance/marksheet/download', 'eSpace\App\Controllers\Admin\PerformanceController@downloadMarksheet');
        Router::get('/performance/marksheet', 'eSpace\App\Controllers\Admin\PerformanceController@marksheet');
        // Marksheets by assessment: marks of every learner, one sheet per assessment
        Router::get('/marksheets', 'eSpace\App\Controllers\AssessmentMarksheetController@adminIndex');
        Router::get('/marksheets/{id}', 'eSpace\App\Controllers\AssessmentMarksheetController@adminShow');
        Router::get('/performance/students/{studentId}/subjects/{subjectId}', 'eSpace\App\Controllers\Admin\PerformanceController@studentSubject');
        Router::get('/performance/students/{studentId}', 'eSpace\App\Controllers\Admin\PerformanceController@studentGeneral');

        // Engagement analytics (eNotes/library/item-bank read, video watched, live-class attendance)
        // - unrestricted, school-wide, with an optional ?department_id= filter
        Router::get('/analytics/engagement', 'eSpace\App\Controllers\Admin\AnalyticsController@engagement');

        // Rewards & Badges - configurable rules (Admin settings area)
        Router::get('/reward-rules', 'eSpace\App\Controllers\Admin\RewardRuleController@index');
        Router::post('/reward-rules', 'eSpace\App\Controllers\Admin\RewardRuleController@store');
        Router::put('/reward-rules/{id}', 'eSpace\App\Controllers\Admin\RewardRuleController@update');
        Router::delete('/reward-rules/{id}', 'eSpace\App\Controllers\Admin\RewardRuleController@destroy');

        // Rewards & Badges - monitoring/overrides
        Router::get('/rewards', 'eSpace\App\Controllers\Admin\StudentAwardController@index');
        Router::post('/rewards', 'eSpace\App\Controllers\Admin\StudentAwardController@store');
        Router::get('/rewards/{id}', 'eSpace\App\Controllers\Admin\StudentAwardController@show');
        Router::put('/rewards/{id}/override', 'eSpace\App\Controllers\Admin\StudentAwardController@override');
        Router::put('/rewards/{id}/revoke', 'eSpace\App\Controllers\Admin\StudentAwardController@revoke');
        Router::put('/rewards/{id}/restore', 'eSpace\App\Controllers\Admin\StudentAwardController@restore');
        Router::put('/rewards/{id}', 'eSpace\App\Controllers\Admin\StudentAwardController@update');

        // Virtual Lab - oversight (objects catalog, all experiments, analytics)
        Router::get('/virtual-lab/objects', 'eSpace\App\Controllers\Admin\VirtualLabController@objects');
        Router::post('/virtual-lab/objects', 'eSpace\App\Controllers\Admin\VirtualLabController@storeObject');
        Router::put('/virtual-lab/objects/{id}', 'eSpace\App\Controllers\Admin\VirtualLabController@updateObject');
        Router::get('/virtual-lab/experiments', 'eSpace\App\Controllers\Admin\VirtualLabController@experiments');
        Router::put('/virtual-lab/experiments/{id}/status', 'eSpace\App\Controllers\Admin\VirtualLabController@setStatus');
        Router::post('/virtual-lab/experiments/bulk-delete', 'eSpace\App\Controllers\Admin\VirtualLabController@bulkDestroy');
        Router::put('/virtual-lab/experiments/{id}/departments', 'eSpace\App\Controllers\Admin\VirtualLabController@setDepartments');
        Router::delete('/virtual-lab/experiments/{id}/departments/{departmentId}', 'eSpace\App\Controllers\Admin\VirtualLabController@withdrawFromDepartment');
        Router::post('/virtual-lab/experiments/{id}/publish', 'eSpace\App\Controllers\Admin\VirtualLabController@publish');
        Router::delete('/virtual-lab/assignments/{id}', 'eSpace\App\Controllers\Admin\VirtualLabController@withdrawAssignment');
        Router::get('/virtual-lab/departments/{id}/classes', 'eSpace\App\Controllers\Admin\VirtualLabController@departmentClasses');
        Router::delete('/virtual-lab/experiments/{id}', 'eSpace\App\Controllers\Admin\VirtualLabController@destroy');
        Router::get('/virtual-lab/experiments/{id}/attempts', 'eSpace\App\Controllers\Admin\VirtualLabController@experimentAttempts');
        Router::get('/virtual-lab/attempts/{id}', 'eSpace\App\Controllers\Admin\VirtualLabController@attemptDetail');
        Router::get('/virtual-lab/experiments/{id}', 'eSpace\App\Controllers\Admin\VirtualLabController@experimentDetail');
        Router::post('/virtual-lab/experiments/{id}/practice/action', 'eSpace\App\Controllers\Admin\VirtualLabController@practiceAction');
        Router::get('/virtual-lab/analytics', 'eSpace\App\Controllers\Admin\VirtualLabController@analytics');

        // System Logs
        Router::get('/logs', 'eSpace\App\Controllers\Admin\LogController@index');
        Router::get('/logs/times', 'eSpace\App\Controllers\Admin\LogController@times');
        Router::get('/logs/report', 'eSpace\App\Controllers\Admin\LogController@report');
        // Tusome at your school: the monthly impact report for the head teacher and board
        Router::get('/impact-report', 'eSpace\App\Controllers\Admin\ImpactReportController@index');
        // What people use: the modules used most, hardly, or not at all, and where people get stuck
        Router::get('/module-use', 'eSpace\App\Controllers\Admin\ModuleUseController@index');
        // what each teacher did on a day (or a range), ranked - printed as a PDF from the dashboard
        Router::get('/teacher-activity-report', 'eSpace\App\Controllers\Admin\TeacherActivityReportController@index');

        // Global search (shared eSpace\App\Controllers\SearchController - see notes there)
        Router::get('/search', 'eSpace\App\Controllers\SearchController@index');
        Router::get('/search/suggestions', 'eSpace\App\Controllers\SearchController@suggestions');
    });

    // Student routes (require student role)
    Router::group(['middleware' => 'auth'], function () {
        Router::get('/student/profile', 'eSpace\App\Controllers\Student\StudentController@profile');
    });

    // Presence heartbeat - shared across every role, see PresenceController
    Router::group(['middleware' => 'auth'], function () {
        Router::post('/presence/ping', 'eSpace\App\Controllers\PresenceController@ping');
        // Easy reading: a person's own text size, contrast and spacing
        Router::get('/reading-settings', 'eSpace\App\Controllers\ReadingSettingsController@show');
        Router::put('/reading-settings', 'eSpace\App\Controllers\ReadingSettingsController@update');
    });

    // Anatomy Explorer settings (BioDigital licence configuration) - shared across every role
    Router::group(['middleware' => 'auth'], function () {
        Router::get('/anatomy/config', 'eSpace\App\Controllers\AnatomyController@config');
    });

    // The weather now, for every dashboard's sky - shared across every role, see WeatherService
    Router::group(['middleware' => 'auth'], function () {
        Router::get('/weather', 'eSpace\App\Controllers\WeatherController@current');
    });

    // Fast eNote pictures: where each picture's quick copies are - every role reads eNotes
    Router::group(['middleware' => 'auth'], function () {
        Router::post('/enote-images/meta', 'eSpace\App\Controllers\ENoteImagesController@meta');
    });
}); // End of auth group

// Dispatch the request
Router::dispatch();
