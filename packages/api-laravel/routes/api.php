<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AiController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CalendarController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\ChatParticipantController;
use App\Http\Controllers\Api\InvitationController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\PivotController;
use App\Http\Controllers\Api\ReminderRuleController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\UniversalEntityController;
use App\Http\Controllers\Api\VirtualEntityController;
use App\Http\Middleware\EnforcePlanQuota;
use App\Http\Middleware\EnsureCapability;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\EnsureUserBelongsToWorkspace;
use App\Http\Middleware\EnsureWorkspaceAdmin;
use App\Http\Middleware\EnsureWorkspaceIsActive;
use Illuminate\Support\Facades\Route;

// No workspace required — infrastructure probe
Route::get('/health', fn () => response()->json(['status' => 'ok']));

// Public ICS calendar feed — token-authenticated, consumed by device calendar apps.
// No workspace/auth middleware: the token identifies the user and their workspace.
// Throttled to blunt token brute-force/scanning of the unauthenticated URL.
Route::get('/calendar/{token}.ics', [CalendarController::class, 'feed'])
    ->middleware('throttle:30,1');

// Supported locales list (cached, no auth required)
Route::get('/locales', fn () => response()->json([
    'supported' => [
        'en', 'es', 'ca', 'gl', 'eu', 'fr', 'de', 'it', 'pt',
        'zh', 'ar', 'ru', 'ja', 'ko', 'nl', 'pl', 'sv', 'da', 'no',
        'fi', 'cs', 'hu', 'ro', 'tr', 'el', 'hr', 'sk', 'bg', 'sr',
        'uk', 'lt', 'lv', 'et', 'sl', 'mk', 'sq', 'bs', 'hi', 'bn',
        'id', 'ms', 'vi', 'th', 'fa', 'ur', 'sw', 'ta', 'te', 'mr',
        'pa', 'tl', 'he', 'zh-TW', 'am', 'az', 'kk', 'uz', 'my', 'km', 'ne',
    ],
    'default' => 'en',
]))->middleware('cache.headers:public;max_age=86400');

// SuperAdmin — no tenant context required, auth + role check only
Route::middleware(['auth:sanctum', EnsureSuperAdmin::class])->group(function () {
    Route::get('/admin/workspaces', [AdminController::class, 'workspaces']);
    Route::put('/admin/workspaces/{id}/disable', [AdminController::class, 'disable']);
    Route::put('/admin/workspaces/{id}/enable', [AdminController::class, 'enable']);
    Route::put('/admin/workspaces/{id}/plan', [AdminController::class, 'changePlan']);
});

// Workspace-scoped routes (EnsureWorkspaceIsActive applied explicitly)
Route::middleware(EnsureWorkspaceIsActive::class)->group(function () {

    // Public — workspace resolved but no auth token required
    Route::get('/settings', [SettingsController::class, 'show']);
    Route::middleware('throttle:auth')->group(function () {
        Route::post('/auth/register', [AuthController::class, 'register']);
        Route::post('/auth/login', [AuthController::class, 'login']);

        // Password reset — workspace-scoped, no email enumeration (M3).
        Route::post('/auth/forgot-password', [PasswordResetController::class, 'forgot']);
        Route::post('/auth/reset-password', [PasswordResetController::class, 'reset']);
    });

    // Public invite lookup — register screen resolves token → email/role (404 if invalid)
    Route::get('/invitations/{token}', [InvitationController::class, 'show'])
        ->middleware('throttle:auth');

    // Protected — workspace + valid Sanctum token + explicit tenant check + rate limit
    Route::middleware(['auth:sanctum', EnsureUserBelongsToWorkspace::class, 'throttle:workspace'])->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        // Re-fetch the authenticated identity (refreshes cached role on the SPA).
        Route::get('/auth/me', [AuthController::class, 'me']);

        // In-app notifications (campana) — personal, any role
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
        Route::patch('/notifications/{id}/read', [NotificationController::class, 'markRead']);
        Route::patch('/notifications/read-all', [NotificationController::class, 'markAllRead']);

        // Personal calendar subscription URL + token rotation + PHI toggle — any role
        Route::get('/calendar/subscribe', [CalendarController::class, 'subscribe']);
        Route::post('/calendar/rotate', [CalendarController::class, 'rotate']);
        Route::patch('/calendar/settings', [CalendarController::class, 'settings']);

        // --- Read-only (all roles incl. viewer) -------------------------------
        Route::get('/entities', [VirtualEntityController::class, 'index']);
        Route::get('/entities/{slug}', [VirtualEntityController::class, 'show']);
        Route::get('/reminder-rules', [ReminderRuleController::class, 'index']);
        Route::get('/data/{entitySlug}/export', [UniversalEntityController::class, 'export']);
        Route::get('/data/{entitySlug}/clave-options', [UniversalEntityController::class, 'claveOptions']);
        Route::get('/data/{entitySlug}', [UniversalEntityController::class, 'index']);
        Route::get('/data/{entitySlug}/{id}', [UniversalEntityController::class, 'show']);

        // --- Data write (member + admin, NOT viewer) --------------------------
        Route::middleware(EnsureCapability::class.':data.write')->group(function () {
            Route::middleware(EnforcePlanQuota::class)->group(function () {
                Route::post('/data/{entitySlug}', [UniversalEntityController::class, 'store']);
            });
            Route::put('/data/{entitySlug}/{id}', [UniversalEntityController::class, 'update']);
            Route::delete('/data/{entitySlug}/{id}', [UniversalEntityController::class, 'destroy']);

            Route::post('/data/{entitySlug}/{id}/pivot/{targetSlug}', [PivotController::class, 'attach']);
            Route::delete('/data/{entitySlug}/{id}/pivot/{targetSlug}/{targetId}', [PivotController::class, 'detach']);
            Route::patch('/data/{entitySlug}/{id}/pivot/{targetSlug}/{targetId}', [PivotController::class, 'updatePivotData']);
        });

        // --- Lead chat: participation (allow-list enforced in controller) -----
        Route::get('/data/{entitySlug}/{id}/chat', [ChatController::class, 'show']);
        Route::get('/chat/threads/{thread}/messages', [ChatController::class, 'messages']);
        Route::post('/chat/threads/{thread}/messages', [ChatController::class, 'sendMessage']);
        Route::get('/chat/threads/{thread}/participants', [ChatParticipantController::class, 'index']);

        // --- Lead chat: activation + participant management (admin only) ------
        Route::middleware(EnsureCapability::class.':chat.manage')->group(function () {
            Route::post('/data/{entitySlug}/{id}/chat/activate', [ChatController::class, 'activate']);
            Route::post('/chat/threads/{thread}/deactivate', [ChatController::class, 'deactivate']);
            Route::get('/chat/threads/{thread}/candidates', [ChatParticipantController::class, 'candidates']);
            Route::post('/chat/threads/{thread}/participants', [ChatParticipantController::class, 'store']);
            Route::delete('/chat/threads/{thread}/participants/{userId}', [ChatParticipantController::class, 'destroy']);
        });

        // --- Workspace management (admin/owner only) --------------------------
        Route::middleware(EnsureWorkspaceAdmin::class)->group(function () {
            // Settings
            Route::patch('/settings', [SettingsController::class, 'update']);

            // Schema management
            Route::post('/entities', [VirtualEntityController::class, 'store']);
            Route::put('/entities/{slug}', [VirtualEntityController::class, 'update']);
            Route::delete('/entities/{slug}', [VirtualEntityController::class, 'destroy']);

            // Appointment reminder rules
            Route::post('/reminder-rules', [ReminderRuleController::class, 'store']);
            Route::delete('/reminder-rules/{id}', [ReminderRuleController::class, 'destroy']);

            // Staff invitations — invite-only registration management
            Route::get('/invitations', [InvitationController::class, 'index']);
            Route::post('/invitations', [InvitationController::class, 'store']);
            Route::delete('/invitations/{id}', [InvitationController::class, 'destroy']);
        });
    });

    // AI endpoints — stricter limit: 5 req/min per workspace to control Claude API costs
    Route::middleware(['auth:sanctum', EnsureUserBelongsToWorkspace::class, 'throttle:ai'])->group(function () {
        Route::post('/ai/infer-schema', [AiController::class, 'inferSchema']);
        Route::post('/ai/suggest-entities', [AiController::class, 'suggestEntities']);
    });

    // Conversational AI — 15 req/min (voice chat + agent wizard)
    Route::middleware(['auth:sanctum', EnsureUserBelongsToWorkspace::class, 'throttle:chat'])->group(function () {
        Route::post('/ai/chat', [AiController::class, 'chat']);
        Route::post('/ai/agent', [AiController::class, 'agent']);
    });
});
