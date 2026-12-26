<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */
$routes->get('/', 'LandingController::redirect');
$routes->get('([a-z]{2})', 'LandingController::index/$1');
$routes->get('([a-z]{2})/privacy', 'LandingController::privacy/$1');
$routes->get('([a-z]{2})/terms', 'LandingController::terms/$1');

// Admin panel (session-based auth)
$routes->get('admin',                              'Admin\AuthController::login');
$routes->get('admin/login',                        'Admin\AuthController::login');
$routes->post('admin/login',                       'Admin\AuthController::login');
$routes->get('admin/logout',                       'Admin\AuthController::logout');

$routes->get('admin/dashboard',                    'Admin\DashboardController::index',         ['filter' => 'adminAuth']);
$routes->get('admin/messages',                     'Admin\MessagesController::index',           ['filter' => 'adminAuth']);
$routes->get('admin/messages/(:num)',              'Admin\MessagesController::thread/$1',       ['filter' => 'adminAuth']);
$routes->post('admin/messages/(:num)/reply',       'Admin\MessagesController::reply/$1',        ['filter' => 'adminAuth']);
$routes->post('admin/messages/(:num)/close',       'Admin\MessagesController::close/$1',        ['filter' => 'adminAuth']);
$routes->post('admin/messages/(:num)/reopen',      'Admin\MessagesController::reopen/$1',       ['filter' => 'adminAuth']);
$routes->get('admin/settings',                     'Admin\SettingsController::index',           ['filter' => 'adminAuth']);
$routes->post('admin/settings',                    'Admin\SettingsController::save',            ['filter' => 'adminAuth']);
$routes->get('admin/faqs',                         'Admin\FaqController::index',                ['filter' => 'adminAuth']);
$routes->get('admin/faqs/create',                  'Admin\FaqController::create',               ['filter' => 'adminAuth']);
$routes->post('admin/faqs',                        'Admin\FaqController::store',                ['filter' => 'adminAuth']);
$routes->get('admin/faqs/(:num)/edit',             'Admin\FaqController::edit/$1',              ['filter' => 'adminAuth']);
$routes->post('admin/faqs/(:num)',                  'Admin\FaqController::update/$1',            ['filter' => 'adminAuth']);
$routes->post('admin/faqs/(:num)/delete',           'Admin\FaqController::delete/$1',            ['filter' => 'adminAuth']);

$routes->get('admin/users',                              'Admin\UsersController::index',                   ['filter' => 'adminAuth']);
$routes->get('admin/users/create',                       'Admin\UsersController::create',                  ['filter' => 'adminAuth']);
$routes->post('admin/users',                             'Admin\UsersController::store',                   ['filter' => 'adminAuth']);
$routes->get('admin/users/(:num)/edit',                  'Admin\UsersController::edit/$1',                 ['filter' => 'adminAuth']);
$routes->post('admin/users/(:num)',                      'Admin\UsersController::update/$1',               ['filter' => 'adminAuth']);
$routes->post('admin/users/(:num)/delete',               'Admin\UsersController::delete/$1',               ['filter' => 'adminAuth']);
$routes->post('admin/users/(:num)/subscription',         'Admin\UsersController::updateSubscription/$1',   ['filter' => 'adminAuth']);
$routes->post('admin/users/(:num)/subscription/cancel',  'Admin\UsersController::cancelSubscription/$1',   ['filter' => 'adminAuth']);
$routes->post('admin/users/(:num)/toggle-vip',           'Admin\UsersController::toggleVip/$1',            ['filter' => 'adminAuth']);

// MCP de OpoTime para los asistentes de IA de cada usuario (Claude, ChatGPT…) + OAuth 2.1
$routes->get('.well-known/oauth-authorization-server', 'Mcp\OAuthController::authorizationServer');
$routes->get('.well-known/oauth-protected-resource', 'Mcp\OAuthController::protectedResource');
$routes->get('.well-known/oauth-protected-resource/mcp', 'Mcp\OAuthController::protectedResource');
$routes->post('oauth/register', 'Mcp\OAuthController::register');
$routes->get('oauth/authorize', 'Mcp\OAuthController::authorize');
$routes->post('oauth/token', 'Mcp\OAuthController::token');
$routes->post('oauth/revoke', 'Mcp\OAuthController::revoke');
$routes->post('mcp', 'Mcp\McpController::handle');
$routes->get('mcp', 'Mcp\McpController::notAllowed');
$routes->delete('mcp', 'Mcp\McpController::notAllowed');
$routes->options('(oauth/(:any)|mcp|\.well-known/(:any))', static function () {
    return response()->setStatusCode(204)
        ->setHeader('Access-Control-Allow-Origin', '*')
        ->setHeader('Access-Control-Allow-Methods', 'GET, POST, DELETE, OPTIONS')
        ->setHeader('Access-Control-Allow-Headers', 'Authorization, Content-Type, Mcp-Protocol-Version, Mcp-Session-Id');
});

$routes->options('api/(:any)', function () {
    return response()->setStatusCode(200);
});

$routes->group('api', static function ($routes) {
    $routes->post('auth/register', 'Api\AuthController::register');
    $routes->post('auth/login', 'Api\AuthController::login');
    $routes->post('auth/google', 'Api\AuthController::googleAuth');
    $routes->get('me', 'Api\AuthController::me', ['filter' => 'auth']);
    $routes->post('auth/logout', 'Api\AuthController::logout', ['filter' => 'auth']);

    // Temas — requieren auth + acceso activo (trial o suscripción)
    $routes->get('topics', 'Api\TopicController::index', ['filter' => ['auth', 'access']]);
    $routes->post('topics', 'Api\TopicController::store', ['filter' => ['auth', 'access']]);
    $routes->put('topics/(:num)', 'Api\TopicController::update/$1', ['filter' => ['auth', 'access']]);
    $routes->delete('topics/(:num)', 'Api\TopicController::delete/$1', ['filter' => ['auth', 'access']]);
    $routes->delete('topics', 'Api\TopicController::deleteBatch', ['filter' => ['auth', 'access']]);

    // Pruebas del proceso activo (tabla exams)
    $routes->get('exams', 'Api\ExamController::index', ['filter' => ['auth', 'access']]);
    $routes->post('exams', 'Api\ExamController::create', ['filter' => ['auth', 'access']]);
    $routes->put('exams/order', 'Api\ExamController::order', ['filter' => ['auth', 'access']]);
    $routes->put('exams/(:num)', 'Api\ExamController::update/$1', ['filter' => ['auth', 'access']]);
    $routes->delete('exams/(:num)', 'Api\ExamController::delete/$1', ['filter' => ['auth', 'access']]);

    // Práctica de casos prácticos e idiomas
    $routes->get('practice', 'Api\PracticeController::index', ['filter' => ['auth', 'access']]);
    $routes->post('practice', 'Api\PracticeController::create', ['filter' => ['auth', 'access']]);
    $routes->delete('practice/(:num)', 'Api\PracticeController::delete/$1', ['filter' => ['auth', 'access']]);

    // Proceso de oposición activo
    $routes->get('process', 'Api\ProcessController::show', ['filter' => ['auth', 'access']]);
    $routes->put('process', 'Api\ProcessController::update', ['filter' => ['auth', 'access']]);
    $routes->post('processes', 'Api\ProcessController::create', ['filter' => ['auth', 'access']]);

    // Sesiones de estudio
    $routes->post('study-sessions', 'Api\StudySessionController::start', ['filter' => ['auth', 'access']]);
    $routes->post('study-sessions/(:num)/end', 'Api\StudySessionController::end/$1', ['filter' => ['auth', 'access']]);
    $routes->get('study-sessions/activity', 'Api\StudySessionController::activity', ['filter' => ['auth', 'access']]);

    // Calendario de estudio
    $routes->get('study-plan', 'Api\StudyPlanController::show', ['filter' => ['auth', 'access']]);
    $routes->post('study-plan', 'Api\StudyPlanController::create', ['filter' => ['auth', 'access']]);
    $routes->delete('study-plan', 'Api\StudyPlanController::delete', ['filter' => ['auth', 'access']]);
    $routes->get('study-plan/calendar', 'Api\StudyPlanController::calendar', ['filter' => ['auth', 'access']]);
    $routes->put('study-plan/settings', 'Api\StudyPlanController::settings', ['filter' => ['auth', 'access']]);
    $routes->post('study-plan/regenerate', 'Api\StudyPlanController::regenerate', ['filter' => ['auth', 'access']]);
    $routes->put('study-plan/paces/(:num)', 'Api\StudyPlanController::pace/$1', ['filter' => ['auth', 'access']]);
    $routes->post('study-plan/exceptions', 'Api\StudyPlanController::addException', ['filter' => ['auth', 'access']]);
    $routes->delete('study-plan/exceptions/(:segment)', 'Api\StudyPlanController::removeException/$1', ['filter' => ['auth', 'access']]);
    $routes->get('study-plan/days/(:segment)', 'Api\StudyPlanController::day/$1', ['filter' => ['auth', 'access']]);
    $routes->put('study-plan/days/(:segment)', 'Api\StudyPlanController::updateDay/$1', ['filter' => ['auth', 'access']]);
    $routes->post('study-plan/days/(:segment)/test', 'Api\StudyPlanController::dayTest/$1', ['filter' => ['auth', 'access']]);

    // Sesión de hoy
    $routes->get('daily-session', 'Api\DailySessionController::show', ['filter' => ['auth', 'access']]);
    $routes->put('daily-session/topics', 'Api\DailySessionController::topics', ['filter' => ['auth', 'access']]);
    $routes->post('daily-session/review-test', 'Api\DailySessionController::reviewTest', ['filter' => ['auth', 'access']]);
    $routes->post('daily-session/topic-test', 'Api\DailySessionController::topicTest', ['filter' => ['auth', 'access']]);
    $routes->post('daily-session/free-test', 'Api\DailySessionController::freeTest', ['filter' => ['auth', 'access']]);
    $routes->post('daily-session/closing-test', 'Api\DailySessionController::closingTest', ['filter' => ['auth', 'access']]);

    // Repasos (con cálculo SM-2)
    $routes->get('topic-reviews/history', 'Api\TopicReviewController::history', ['filter' => ['auth', 'access']]);
    $routes->get('topic-reviews/today', 'Api\TopicReviewController::today', ['filter' => ['auth', 'access']]);
    $routes->post('topic-reviews', 'Api\TopicReviewController::create', ['filter' => ['auth', 'access']]);

    // Simulacros
    $routes->get('mock-exams', 'Api\MockExamController::index', ['filter' => ['auth', 'access']]);
    $routes->post('mock-exams', 'Api\MockExamController::create', ['filter' => ['auth', 'access']]);
    $routes->post('mock-exams/(:num)/complete', 'Api\MockExamController::complete/$1', ['filter' => ['auth', 'access']]);

    // Banco de preguntas tipo test
    $routes->get('questions', 'Api\QuestionController::index', ['filter' => ['auth', 'access']]);
    $routes->get('questions/summary', 'Api\QuestionController::summary', ['filter' => ['auth', 'access']]);
    $routes->post('questions', 'Api\QuestionController::store', ['filter' => ['auth', 'access']]);
    $routes->post('questions/import', 'Api\QuestionController::import', ['filter' => ['auth', 'access']]);
    $routes->post('questions/assign', 'Api\QuestionController::assign', ['filter' => ['auth', 'access']]);
    $routes->put('questions/(:num)', 'Api\QuestionController::update/$1', ['filter' => ['auth', 'access']]);
    $routes->delete('questions/(:num)', 'Api\QuestionController::delete/$1', ['filter' => ['auth', 'access']]);
    $routes->delete('questions', 'Api\QuestionController::deleteBatch', ['filter' => ['auth', 'access']]);

    // Simulacros tipo test
    $routes->get('tests', 'Api\TestController::index', ['filter' => ['auth', 'access']]);
    $routes->post('tests', 'Api\TestController::create', ['filter' => ['auth', 'access']]);
    $routes->post('tests/available', 'Api\TestController::available', ['filter' => ['auth', 'access']]);
    $routes->get('tests/(:num)', 'Api\TestController::show/$1', ['filter' => ['auth', 'access']]);
    $routes->post('tests/(:num)/complete', 'Api\TestController::complete/$1', ['filter' => ['auth', 'access']]);
    $routes->delete('tests/(:num)', 'Api\TestController::delete/$1', ['filter' => ['auth', 'access']]);

    $routes->get('tests/(:num)/insights', 'Api\OppyController::testInsights/$1', ['filter' => ['auth', 'access']]);

    // Oppy, la mascota: consejos, mensajes del asistente de IA y chat con clave propia
    $routes->get('oppy', 'Api\OppyController::index', ['filter' => ['auth', 'access']]);
    $routes->post('oppy/notes/read', 'Api\OppyController::markRead', ['filter' => ['auth', 'access']]);
    $routes->delete('oppy/notes/(:num)', 'Api\OppyController::deleteNote/$1', ['filter' => ['auth', 'access']]);
    $routes->get('oppy/ai', 'Api\OppyController::aiSettings', ['filter' => ['auth', 'access']]);
    $routes->put('oppy/ai', 'Api\OppyController::saveAiSettings', ['filter' => ['auth', 'access']]);
    $routes->delete('oppy/ai', 'Api\OppyController::deleteAiSettings', ['filter' => ['auth', 'access']]);
    $routes->post('oppy/chat', 'Api\OppyController::chat', ['filter' => ['auth', 'access']]);

    // Conexión de asistentes de IA al MCP
    $routes->get('mcp/connections', 'Api\AiConnectionController::index', ['filter' => ['auth', 'access']]);
    $routes->post('mcp/tokens', 'Api\AiConnectionController::createToken', ['filter' => ['auth', 'access']]);
    $routes->delete('mcp/connections/(:num)', 'Api\AiConnectionController::revoke/$1', ['filter' => ['auth', 'access']]);
    $routes->get('oauth/authorize', 'Api\AiConnectionController::consentInfo', ['filter' => ['auth', 'access']]);
    $routes->post('oauth/authorize', 'Api\AiConnectionController::consent', ['filter' => ['auth', 'access']]);

    // Apuntes por tema (editor de texto) y preguntas falladas enviadas a los apuntes
    $routes->get('notes', 'Api\NoteController::index', ['filter' => ['auth', 'access']]);
    $routes->get('notes/search', 'Api\NoteController::search', ['filter' => ['auth', 'access']]);
    $routes->post('notes/failures', 'Api\NoteController::addFailures', ['filter' => ['auth', 'access']]);
    $routes->get('notes/topics/(:num)', 'Api\NoteController::show/$1', ['filter' => ['auth', 'access']]);
    $routes->put('notes/topics/(:num)', 'Api\NoteController::save/$1', ['filter' => ['auth', 'access']]);

    // Anexos: fuentes de información que amplían los temas
    $routes->get('annexes', 'Api\AnnexController::index', ['filter' => ['auth', 'access']]);
    $routes->post('annexes', 'Api\AnnexController::store', ['filter' => ['auth', 'access']]);
    $routes->get('annexes/(:num)', 'Api\AnnexController::show/$1', ['filter' => ['auth', 'access']]);
    $routes->put('annexes/(:num)', 'Api\AnnexController::update/$1', ['filter' => ['auth', 'access']]);
    $routes->put('annexes/(:num)/content', 'Api\AnnexController::saveContent/$1', ['filter' => ['auth', 'access']]);
    $routes->delete('annexes/(:num)', 'Api\AnnexController::delete/$1', ['filter' => ['auth', 'access']]);

    // Bloques (categorías de temas)
    $routes->get('topic-categories', 'Api\TopicCategoryController::index', ['filter' => ['auth', 'access']]);
    $routes->post('topic-categories', 'Api\TopicCategoryController::create', ['filter' => ['auth', 'access']]);

    // Preferencias de usuario
    $routes->get('preferences', 'Api\PreferenceController::index', ['filter' => 'auth']);
    $routes->put('preferences/(:segment)', 'Api\PreferenceController::update/$1', ['filter' => 'auth']);

    // FAQs
    $routes->get('faqs', 'Api\FaqController::index', ['filter' => 'auth']);

    // Oposiciones (catálogo compartido — solo auth, sin access, para usarse en onboarding)
    $routes->get('oposiciones', 'Api\OposicionController::index', ['filter' => 'auth']);
    $routes->get('oposiciones/search', 'Api\OposicionController::search', ['filter' => 'auth']);
    $routes->post('oposiciones', 'Api\OposicionController::create', ['filter' => 'auth']);
    $routes->get('oposiciones/(:num)/suggested-topics', 'Api\OposicionController::suggestedTopics/$1', ['filter' => 'auth']);
    $routes->get('oposiciones/(:num)/suggested-process', 'Api\OposicionController::suggestedProcess/$1', ['filter' => 'auth']);

    // Perfil
    $routes->patch('profile/oposicion', 'Api\ProfileController::updateOposicion', ['filter' => 'auth']);
    $routes->post('profile/password', 'Api\ProfileController::changePassword', ['filter' => 'auth']);
    $routes->delete('profile/data', 'Api\ProfileController::resetData', ['filter' => ['auth', 'access']]);

    // Mensajes al admin
    $routes->post('messages', 'Api\MessageController::store', ['filter' => ['auth', 'access']]);
    $routes->get('messages',  'Api\MessageController::index', ['filter' => 'auth']);
});
