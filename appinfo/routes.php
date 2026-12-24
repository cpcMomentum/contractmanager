<?php

declare(strict_types=1);

return [
    'routes' => [
        // Page routes
        ['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],

        // Contract API routes
        ['name' => 'contract#index', 'url' => '/api/contracts', 'verb' => 'GET'],
        ['name' => 'contract#archived', 'url' => '/api/contracts/archived', 'verb' => 'GET'],
        ['name' => 'contract#trash', 'url' => '/api/contracts/trash', 'verb' => 'GET'],
        ['name' => 'contract#permissions', 'url' => '/api/contracts/permissions', 'verb' => 'GET'],
        ['name' => 'contract#vendors', 'url' => '/api/contracts/vendors', 'verb' => 'GET'],
        ['name' => 'contract#searchUsers', 'url' => '/api/contracts/users/search', 'verb' => 'GET'],
        ['name' => 'contract#searchGroups', 'url' => '/api/contracts/groups/search', 'verb' => 'GET'],
        ['name' => 'contract#transferPreview', 'url' => '/api/contracts/transfer-preview', 'verb' => 'GET'],
        ['name' => 'contract#transfer', 'url' => '/api/contracts/transfer', 'verb' => 'POST'],
        ['name' => 'contract#show', 'url' => '/api/contracts/{id}', 'verb' => 'GET'],
        ['name' => 'contract#create', 'url' => '/api/contracts', 'verb' => 'POST'],
        ['name' => 'contract#update', 'url' => '/api/contracts/{id}', 'verb' => 'PUT'],
        ['name' => 'contract#destroy', 'url' => '/api/contracts/{id}', 'verb' => 'DELETE'],
        ['name' => 'contract#getReminderOptOut', 'url' => '/api/contracts/{id}/reminder-optout', 'verb' => 'GET'],
        ['name' => 'contract#setReminderOptOut', 'url' => '/api/contracts/{id}/reminder-optout', 'verb' => 'PUT'],
        ['name' => 'contract#setCategory', 'url' => '/api/contracts/{id}/category', 'verb' => 'PUT'],
        ['name' => 'contract#archive', 'url' => '/api/contracts/{id}/archive', 'verb' => 'POST'],
        ['name' => 'contract#restore', 'url' => '/api/contracts/{id}/restore', 'verb' => 'POST'],
        ['name' => 'contract#restoreFromTrash', 'url' => '/api/contracts/{id}/restore-from-trash', 'verb' => 'POST'],
        ['name' => 'contract#deletePermanently', 'url' => '/api/contracts/{id}/permanent', 'verb' => 'DELETE'],
        ['name' => 'contract#emptyTrash', 'url' => '/api/contracts/trash/empty', 'verb' => 'POST'],

        // Mobile API v1, read-only (docs/api.md)
        ['name' => 'apiV1#capabilities', 'url' => '/api/v1/capabilities', 'verb' => 'GET'],
        ['name' => 'apiV1#contracts', 'url' => '/api/v1/contracts', 'verb' => 'GET'],
        ['name' => 'apiV1#contract', 'url' => '/api/v1/contracts/{id}', 'verb' => 'GET'],
        ['name' => 'apiV1#document', 'url' => '/api/v1/contracts/{id}/document', 'verb' => 'GET'],
        ['name' => 'apiV1#deadlines', 'url' => '/api/v1/deadlines', 'verb' => 'GET'],
        ['name' => 'apiV1#costs', 'url' => '/api/v1/costs', 'verb' => 'GET'],

        // Mobile subscription (store-entitlement-v2), open to every account
        ['name' => 'mobileLicense#status', 'url' => '/api/v1/license/status', 'verb' => 'GET'],
        ['name' => 'mobileLicense#binding', 'url' => '/api/v1/license/store/binding', 'verb' => 'POST'],
        ['name' => 'mobileLicense#refresh', 'url' => '/api/v1/license/store/refresh', 'verb' => 'POST'],

        // Address book link of the contract partner
        ['name' => 'contact#status', 'url' => '/api/contacts/status', 'verb' => 'GET'],
        ['name' => 'contact#search', 'url' => '/api/contacts/search', 'verb' => 'GET'],
        ['name' => 'contact#resolve', 'url' => '/api/contacts/resolve', 'verb' => 'GET'],

        // Category API routes
        ['name' => 'category#index', 'url' => '/api/categories', 'verb' => 'GET'],
        ['name' => 'category#create', 'url' => '/api/categories', 'verb' => 'POST'],
        ['name' => 'category#update', 'url' => '/api/categories/{id}', 'verb' => 'PUT'],
        ['name' => 'category#destroy', 'url' => '/api/categories/{id}', 'verb' => 'DELETE'],

        // User Settings API routes
        ['name' => 'settings#get', 'url' => '/api/settings', 'verb' => 'GET'],
        ['name' => 'settings#update', 'url' => '/api/settings', 'verb' => 'PUT'],
        ['name' => 'settings#resetCalendarFeedToken', 'url' => '/api/settings/calendar-feed/reset', 'verb' => 'POST'],
        ['name' => 'settings#backupNow', 'url' => '/api/settings/backup/now', 'verb' => 'POST'],
        ['name' => 'import#preview', 'url' => '/api/import/preview', 'verb' => 'POST'],
        ['name' => 'import#import', 'url' => '/api/import', 'verb' => 'POST'],

        // Public iCalendar feed (token-authenticated, #68)
        ['name' => 'calendar#feed', 'url' => '/feed/{token}/contracts.ics', 'verb' => 'GET'],

        // Admin Settings API routes
        ['name' => 'settings#getAdmin', 'url' => '/api/settings/admin', 'verb' => 'GET'],
        ['name' => 'settings#updateAdmin', 'url' => '/api/settings/admin', 'verb' => 'PUT'],

        // Permission Settings API routes (Admin only)
        ['name' => 'settings#getPermissions', 'url' => '/api/settings/permissions', 'verb' => 'GET'],
        ['name' => 'settings#updatePermissions', 'url' => '/api/settings/permissions', 'verb' => 'PUT'],
        ['name' => 'settings#searchPrincipals', 'url' => '/api/settings/search-principals', 'verb' => 'GET'],

        // „Was ist neu?"-Fenster (#415)
        ['name' => 'whatsNew#index', 'url' => '/api/whatsnew',      'verb' => 'GET'],
        ['name' => 'whatsNew#all',   'url' => '/api/whatsnew/all',  'verb' => 'GET'],
        ['name' => 'whatsNew#seen',  'url' => '/api/whatsnew/seen', 'verb' => 'POST'],

        // AI Extraction API routes
        ['name' => 'extraction#status', 'url' => '/api/extraction/status', 'verb' => 'GET'],
        ['name' => 'extraction#extract', 'url' => '/api/extraction/extract', 'verb' => 'POST'],
        ['name' => 'extraction#poll', 'url' => '/api/extraction/poll/{taskId}', 'verb' => 'POST'],

        // Berichte (WerkPlus, vw_reports)
        ['name' => 'report#status',   'url' => '/api/reports',        'verb' => 'GET'],
        ['name' => 'report#download', 'url' => '/api/reports/{type}', 'verb' => 'POST'],

        // WerkPlus-Lizenz (entitlement-v1), nur Nextcloud-Admins
        ['name' => 'license#show',     'url' => '/api/license',         'verb' => 'GET'],
        ['name' => 'license#activate', 'url' => '/api/license',         'verb' => 'PUT'],
        ['name' => 'license#trial',    'url' => '/api/license/trial',   'verb' => 'POST'],
        ['name' => 'license#refresh',  'url' => '/api/license/refresh', 'verb' => 'POST'],
        ['name' => 'license#destroy',  'url' => '/api/license',         'verb' => 'DELETE'],

        // KI-Zugriff über MCP (WerkPlus vw_mcp). Bearer-Token statt Sitzung, keine OCS-Route.
        ['name' => 'mcp#handle', 'url' => '/mcp', 'verb' => 'POST'],
        ['name' => 'mcp#methodNotAllowed', 'url' => '/mcp', 'verb' => 'GET'],
        ['name' => 'mcp#methodNotAllowed', 'url' => '/mcp', 'verb' => 'DELETE', 'postfix' => 'delete'],
        ['name' => 'mcpMetadata#protectedResource', 'url' => '/mcp/oauth-protected-resource', 'verb' => 'GET'],
        ['name' => 'mcpSettings#show', 'url' => '/api/settings/mcp', 'verb' => 'GET'],
        ['name' => 'mcpSettings#update', 'url' => '/api/settings/mcp', 'verb' => 'PUT'],
        ['name' => 'mcpSettings#block', 'url' => '/api/settings/mcp/accesses/{id}/block', 'verb' => 'POST'],
        ['name' => 'mcpSettings#unblock', 'url' => '/api/settings/mcp/accesses/{id}/unblock', 'verb' => 'POST'],
        ['name' => 'mcpKey#index', 'url' => '/api/mcp/keys', 'verb' => 'GET'],
        ['name' => 'mcpKey#create', 'url' => '/api/mcp/keys', 'verb' => 'POST'],
        ['name' => 'mcpKey#destroy', 'url' => '/api/mcp/keys/{id}', 'verb' => 'DELETE'],
    ]
];
