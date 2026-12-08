Neora Core — Project State
Plugin: neora-core (NeoraStudio\NeoraCore)
Version: 0.1.0
Minimum Requirements: PHP 8.1+, WordPress 6.3+
Verified Test Suite: OK (230 tests, 2682 assertions) (composer test / phpunit --do-not-cache-result)
Last Verified Milestone: CPT Cover Image System & Companion Theme Integration (neora-theme v1.0.1)
Milestone History & Verification Status
Stage Scope Verified Test Status
Phase 0B (Baseline) Core DI container, ModuleManager, BrandingService v2 (CssVariables), Multi-provider SMS + SmsQueue + OtpManager + PhoneNumber, CurrencyService, ServicesModule, PortfolioModule, PolylangModule, WooCommerceBridgeModule, Admin glass UI (neora-admin.css), AuthModule REST endpoints Baseline verified prior to Phase 1
Phase 1 (apply-phase1.php) Frontend Glassmorphism Design System (neora-ui.css, neora-ui.js), FrontendAssets, UiComponents, dynamic white-label .neora-ui token bridge in BrandingService, conditional asset loading, RTL/LTR logical CSS engine OK (182 tests, 1606 assertions)
Phase 2 (apply-phase2.php) SMS OTP Frontend UI ([neora_auth] card & accessible modal), initial [neora_account] panel (UserPanelModule), neora-auth-account.css & .js, global template helpers OK (190 tests, 1749 assertions)
User Panel Upgrade (apply-user-panel.php) Complete modular 10-section User Account System (AccountService, SupportTicketService, CommerceAccountService, upgraded UserPanelModule), 19 Account REST routes, conditional WooCommerce / LMS / Booking module integration, bilingual i18n (en_US + fa_IR), WP Block Theme layout isolation & avatar upload/removal fixes OK (197 tests, 2208 assertions)
Security Phase A1 (apply-security-phase-a1.php) Separated OTP cooldown state (neora_otp_cd_) from challenge state (neora_otp_) and added sliding hourly/daily recipient quotas (OtpManager); redacted OTP codes, pattern args & payloads and masked mobile numbers in sandbox/debug logs (SmsManager, MelipayamakClient, AuthModule); encrypted SMS credentials on initial add_option() saves via pre_add_option_ (SettingsPage); synced i18n OK (204 tests, 2289 assertions)
Security Phase A2 (apply-security-phase-a2.php) Consolidated mobile-change OTP flows into AccountService while preserving /account/mobile/* and /auth/change-mobile/* routes; user-scoped OTPs (change_mobile_{user_id}); dual-format (+989.../09...) uniqueness & unchanged checks; atomic verification lock (neora_lock_otp_user_); IP + per-user rate limits; step-up current_password for privileged/password-initialized accounts; synced i18n OK (208 tests, 2329 assertions)
Security Phase A3 (apply-security-phase-a3.php) Hardened password & email changes: neora_password_initialized tracking, removed blanket ! $has_mobile bypass, required user-scoped SMS OTP (password_setup{user_id}) for first-time setup via /account/security/password/send-otp, added brute-force rate limits & WP_Session_Tokens::destroy_others() revocation; added pending-email verification (neora_pending_email, wp_mail 6-digit code, atomic lock neora_lock_email_user, /account/email/{send-otp,confirm,cancel}) and conditional UI; synced i18n OK (211 tests, 2480 assertions)
Security Phase A4 (apply-security-phase-a4.php) Dedicated support ticket CPT caps (manage_neora_tickets + mapped neora_ticket/neora_tickets caps, map_meta_cap => true, show_in_rest => false), role provisioning via Bootstrap::activate() & ensure_capabilities() (neora_ticket_staff_roles, cleaned on uninstall.php), private ticket storage, strict author/ownership & active status checks, pre_get_comments ticket reply exclusion, check_ticket_access_permission REST guard; synced i18n OK (213 tests, 2513 assertions)
Security Phase B1 (apply-security-phase-b1.php) Deferred neora_mobile sync until after is_user_allowed_otp_login() succeeds and blocked stale legacy/external mobile takeovers; eliminated mixed-role OTP bypass via array_diff and expanded privileged cap checks across AuthModule & AccountService; added neora_auth_allow_registration policy, clean REST logout current-user clearing, open-redirect protection (AuthModule::sanitize_redirect_url() + frontend origin check), /64 IPv6 subnet bucket normalization, and verify-budget charging on 403 role blocks; synced i18n OK (216 tests, 2540 assertions)
Security Phase B2 (apply-security-phase-b2.php) Fail-closed trusted-proxy IP resolution (neora_auth_trusted_proxies CIDR/IP allowlist, right-to-left hop traversal, unified AuthModule/AccountService IP resolution); cross-purpose global per-recipient SMS quotas (neora_otp_qgh, neora_otp_qgd_); pre-step-up email cooldown ordering; full WP_Session_Tokens::destroy_all() session rotation on password change; 64-hex SHA-256 session verifier validation under neora_lock_sess_user_; mobile_stepup rate limits; deduplicated login activity logging; strict user ID consistency & neora_auth_me_payload secret scrubbing; synced i18n OK (219 tests, 2593 assertions)
Security Phase C (apply-security-phase-c.php) Hardened Admin Settings & Branding boundaries (SmsSettings constant-backed DB secret cleanup, field limits, #fragment rejection; BrandingService CSS injection token filtering; SettingsPage tab/callback sanitization); Commerce & WC boundaries (CommerceAccountService order limit clamp/IDOR fail-closed, pre-write address email validation & ISO-2 country normalization, action_url sanitization; WooCommerceBridgeModule OTP eligibility & dual-format checkout phone uniqueness, render_settings_tab cap guard; UserPanelModule tab/URL/privileged UI guards); Avatar binary raster validation (@getimagesize), attachment/temp cleanup, URL scheme checks & JS blob revocation; complete uninstall.php cleanup (parameterized queue jobs, dynamic neora_otp_/neora_lock_* transients/locks, neora* user meta, opt-in CPT purge); synced i18n OK (225 tests, 2647 assertions)
CPT Cover Images & Companion Theme Alignment (patch-cover-images.php + patch-cover-test-fix.php + patch-test-errorlog.php) Added shared CoverImageHelper (src/Core/CoverImageHelper.php) & WP Media metabox picker (assets/admin/neora-metabox-media.js, AdminMenu) for Services (_neora_service_cover_id, _neora_service_cover_fit) and Portfolio (_neora_portfolio_cover_id, _neora_portfolio_cover_fit) with Featured Image fallback, nonce/capability & image-attachment validation, Polylang copy-meta sync, public cover helpers (src/Support/Functions.php), 1-to-1 i18n sync, CoverImageHelperTest, error_log child-process stubbing in Phase2AuthAndAccountTest; paired with responsive Ice-Glass & Pastel-Bento companion theme (wp-content/themes/neora-theme v1.0.1) featuring local .woff2 font auto-loader, Polylang-aware search, mobile header/drawer layout, and responsive card cover rendering OK (230 tests, 2682 assertions)
Core Architecture & Registered Services
Container Bindings (src/Core/Bootstrap.php)
neora.hooks → HookRegistry
neora.module_state → ModuleStateStore
neora.migrations → MigrationRunner (runs M001NormalizeModuleKeys + filterable neora_core_migrations)
neora.branding → BrandingService (admin & frontend .neora-ui CSS token generators)
neora.currency → CurrencyService
neora.sms → MelipayamakClient
neora.sms_manager → SmsManager (MelipayamakProvider, TwilioProvider, WebhookProvider)
neora.sms_queue → SmsQueue
neora.otp → OtpManager
neora.frontend_assets → FrontendAssets (added in Phase 1)
Lifecycle & Capability Provisioning (Bootstrap & Uninstall)
Bootstrap::activate() and runtime initialization call SupportTicketService::ensure_capabilities() (tracked via neora_ticket_caps_version) to provision dedicated ticket capabilities onto staff roles (administrator by default, filterable via neora_ticket_staff_roles).
uninstall.php removes neora_ticket_caps_version and strips dedicated ticket capabilities from configured staff roles on plugin uninstall.
Registered Feature Modules (Bootstrap::register_modules())
AdminMenu — White-label admin menu, dashboard, module cards (neora-admin.css) and CPT metabox Media Library assets (neora-metabox-media.js)
ServicesModule (neora/services) — service CPT + pricing/code meta + dedicated card cover & fit meta (_neora_service_cover_id, _neora_service_cover_fit via CoverImageHelper)
PortfolioModule (neora/portfolio) — neora_portfolio CPT + client/project meta + dedicated card cover & fit meta (_neora_portfolio_cover_id, _neora_portfolio_cover_fit via CoverImageHelper)
AuthModule (neora/auth) — SMS OTP REST auth + [neora_auth] glassmorphism card/modal UI
UserPanelModule (neora/account) — Complete 10-section modular frontend account system ([neora_account], 23 REST routes, registers neora.account in container) (added in Phase 2, upgraded in apply-user-panel.php and Phases A2–A4)
SettingsPage — Modular admin settings tabs (neora-admin.css, branding, currency, SMS/OTP; encrypts SMS secrets on both pre_add_option_ and pre_update_option_)
PolylangModule (neora/polylang) — Multilingual locale/RTL/meta/string sync (including service & portfolio cover/fit meta keys)
WooCommerceBridgeModule (neora/woocommerce) — WooCommerce currency/SMS bridge
Phase 1: Frontend Glassmorphism Design System
Assets & Services
assets/frontend/neora-ui.css: Scoped strictly under .neora-ui using CSS logical properties (padding-inline, margin-block-end, inset-inline-*) for automatic rtl/ltr parity. Includes .neora-ui-ambient, .neora-ui-card, .neora-ui-shell, .neora-ui-nav, .neora-ui-btn, .neora-ui-badge, .neora-ui-alert, .neora-ui-empty, .neora-ui-phone-group, .neora-ui-otp-group, .neora-ui-modal, .neora-ui-toast-stack, dark glass tokens ([data-neora-theme="dark"]), and prefers-reduced-motion accessibility rules.
assets/frontend/neora-ui.js (window.NeoraUI):
normalizeDigits(), initOtpInputs() (RTL/LTR-safe digit entry, backspace, arrow keys, multi-digit paste, neora:otp-complete event)
toast(), openModal(), closeModal() (Escape key & backdrop close)
src/Services/Frontend/FrontendAssets.php:
Registers neora-core-ui CSS & JS handles on wp_enqueue_scripts (priority 5), enqueues only when requested (wp_enqueue_scripts priority 90 or immediate enqueue()), and injects dynamic brand CSS variables via BrandingService::build_frontend_inline_css().
Detects RTL via Polylang (pll_current_language('is_rtl')), WordPress is_rtl(), or locale fallback, filterable with neora_core_is_rtl.
Exposes get_frontend_config() (neoraUiConfig), get_theme_variant() (neora_core_frontend_theme), get_root_attributes(), and render_root_attributes().
src/Services/Frontend/UiComponents.php:
Escaped static component builders: button(), badge(), alert(), empty_state(), phone_field(), otp_field().
src/Services/Branding/BrandingService.php:
Added get_frontend_css_variables() (--neora-primary-rgb, --neora-primary-soft, --neora-primary-border, sanitized neora_core_frontend_design_tokens filter) and build_frontend_inline_css().
Phase 2: SMS Authentication UI ([neora_auth]) & OTP Hardening
Shortcode & Helper Functions:
[neora_auth] (mode: card | modal, id, redirect, title, subtitle, theme, trigger_label, trigger_variant, show_when_logged_in, class)
Global helpers in src/Support/Functions.php:
Phase 1: neora_frontend_assets(), neora_enqueue_ui(), neora_is_rtl(), neora_ui_root_attributes()
Phase 2: neora_render_auth_form(), neora_render_auth_modal(), neora_render_account_panel(), neora_account_url() (filter: neora_account_url)
CPT Cover Helpers: neora_get_service_cover_id(), neora_get_service_cover_url(), neora_get_service_cover_fit(), neora_get_portfolio_cover_id(), neora_get_portfolio_cover_url(), neora_get_portfolio_cover_fit()
REST Endpoints (neora/v1) in AuthModule:
POST /neora/v1/auth/send-otp
POST /neora/v1/auth/verify-otp
GET /neora/v1/auth/countries
GET /neora/v1/auth/me (check_authenticated_user)
POST /neora/v1/auth/logout (check_authenticated_user)
POST /neora/v1/auth/change-mobile/send (check_authenticated_user; delegates to AccountService with current_password step-up and neora_auth_* compatibility codes)
POST /neora/v1/auth/change-mobile/verify (check_authenticated_user; delegates to AccountService under atomic lock with neora_auth_* compatibility codes)
OTP Quota, Redaction & Storage Security:
OtpManager separates per-request cooldown transients (neora_otp_cd_) from active verification challenge transients (neora_otp_) so max-attempt deletion cannot bypass cooldown, and enforces sliding hourly/daily recipient quotas (neora_otp_qh_, neora_otp_qd_; filterable via neora_otp_hourly_limit and neora_otp_daily_limit).
SmsManager::mask_mobile(), MelipayamakClient, and AuthModule redact OTP codes, pattern arguments, and message payloads and mask mobile numbers across all sandbox and debug logs.
Frontend Assets:
Handle neora-core-auth-account (assets/frontend/neora-auth-account.css & assets/frontend/neora-auth-account.js, window.NeoraAuthAccount, localized object neoraAuthAccountConfig including emailSendOtpUrl, emailConfirmUrl, emailCancelUrl, and passwordSendOtpUrl).
Signed-in members see a verified card with links to neora_account_url() and wp_logout_url(). Guests on [neora_account] automatically fall back to the SMS OTP login card when AuthModule is available.
Complete Modular User Account System ([neora_account])
Module & Domain Services (src/Modules/Account/)
UserPanelModule.php (neora/account, default enabled, has_rewrite_rules() === false):
Boots neora_ticket CPT registration, pre_get_comments ticket reply isolation, [neora_account] shortcode, 23 REST routes, pre_get_avatar_data filter, and lifecycle hooks (wp_login, neora_auth_user_logged_in, neora_auth_user_registered setting neora_password_initialized = '0', after_password_reset setting neora_password_initialized = '1').
Supports URL tab selection (?neora_tab=..., aliasing overview → dashboard) and per-user theme preference (auto, light, dark), plus WP Block Theme alignwide breakout and theme-isolated RTL/LTR typography rules.
Gates /account/tickets/(?P<id>\d+)* routes via check_ticket_access_permission() (calls SupportTicketService::can_access_ticket()).
AccountService.php:
Profile normalization, WordPress get_avatar() filter integration, avatar removal (remove_avatar()), and validated 2 MB JPG/PNG/WebP uploads via wp-admin/includes/{file,image,media}.php (wp_handle_upload, wp_insert_attachment, wp_generate_attachment_metadata).
Consolidated OTP-verified mobile number change (user-scoped change_mobile{user_id} purpose via OtpManager): enforces dual-format (+989... and 09...) uniqueness & unchanged checks, IP + per-user rate limits, step-up current_password verification for privileged or password-initialized accounts, atomic verification lock (neora_lock_otp_user<md5>) with race uniqueness re-check, and syncs _neora_mobile, _neora_mobile_local, neora_mobile_country, and billing_phone.
Hardened password management: explicitly tracks META_PASSWORD_INITIALIZED (neora_password_initialized via is_password_initialized()), removes the blanket ! $has_mobile bypass, requires current_password for all initialized, privileged, or non-OTP accounts, requires user-scoped SMS OTP verification (password_setup{user_id}) for first-time setup on uninitialized OTP-only accounts, rate-limits failed verifications (PASSWORD_FAIL_LIMIT = 5), and revokes other active sessions via WP_Session_Tokens::destroy_others() after updating the password.
Pending-email verification: POST /account/profile never mutates user_email directly; email changes require re-authentication (current_password or user-scoped email_change{user_id} SMS OTP for passwordless OTP-only accounts), store a hashed 6-digit verification code + expiry (EMAIL_VERIFY_TTL = 1800) + attempts (EMAIL_MAX_ATTEMPTS = 5) + cooldown (EMAIL_COOLDOWN_SECONDS = 60) in META_PENDING_EMAIL (neora_pending_email), deliver verification codes exclusively via wp_mail, confirm under atomic lock (neora_lock_email_user<md5>) with race email_exists() re-check, and support cancellation.
Active session listing & revocation via WP_Session_Tokens (destroy_others(), destroy(), or targeted verifier revocation in session_tokens user meta).
Login tracking (_neora_last_login, _neora_login_count) & capped activity log (_neora_activity_log, max 25 items).
Notifications inbox (_neora_notifications, max 40 items, filterable via neora_account_notifications) & communication preferences (_neora_notification_prefs: sms_security, sms_orders, email_updates, email_digest).
Personal data JSON export + wp_create_user_request(..., 'export_personal_data').
Language & glass appearance settings (locale, _neora_theme_preference) and admin-protected account deletion requests (neora_deletion_request + wp_create_user_request(..., 'remove_personal_data'), requires typing DELETE and blocks manage_options users).
CommerceAccountService.php (Conditional Integration):
Orders & Payments: Enabled only when WooCommerce is active & wc_get_orders exists. Displays orders in Toman (neora_format_toman()) or WC currency, plus invoice detail modal with line items, transaction ID, and refunds with strict customer/admin ownership checks.
Addresses: Enabled when WooCommerce is active or neora_account_addresses_enabled filter returns true. Full billing (+ phone, email) & shipping CRUD persisted to standard {type}{field} user meta.
My Services & Content: Enabled when WC downloads (wc_get_customer_available_downloads), WC Subscriptions (wcs_get_users_subscriptions), a hooked neora_account_service_items provider (LMS/bookings/memberships), or neora_account_services_enabled filter is active. Never shown on plain corporate sites.
SupportTicketService.php:
Registers private CPT neora_ticket (public => false, show_in_rest => false, rewrite => false, submenu under users.php, capability_type => ['neora_ticket', 'neora_tickets'], map_meta_cap => true, CAP_MANAGE_TICKETS = 'manage_neora_tickets') and replies via neora_ticket_reply comments.
Creates new tickets as post_status => 'private' (queries ['private', 'publish']), rejects unauthenticated / zero user IDs and unowned (post_author <= 0) tickets for non-staff, enforces active ticket statuses and valid transitions (open, answered, closed), defensively filters get_user_tickets(), and isolates neora_ticket_reply comments from general queries via exclude_ticket_comments() hooked to pre_get_comments.
Supports departments (general, technical, billing, account), priorities (low, normal, high), statuses (open, answered, closed), modal thread viewer, replies, and close/reopen actions.
Account Sections (10 Built-In)
Dashboard (dashboard, aliases overview): Welcome metrics, unread count, active sessions, orders/tickets count, quick actions, recent unread notifications, recent activity log.
My Profile (profile): Avatar upload/removal, mobile & email verification badges, personal info form, pending email verification banner + confirmation code / cancel UI, two-step OTP mobile change flow with conditional step-up current_password field.
Security & Privacy (security): Conditional password initialization (SMS OTP send/code for uninitialized OTP-only users) or password change (current_password), last sign-in metadata, active device session list with individual & "Sign Out Other Devices" revocation, JSON personal data & GDPR export.
Orders & Payments (orders, conditional): Order history, printable invoice detail modal, refund breakdown.
Addresses (addresses, conditional): Billing & shipping address CRUD.
Notifications (notifications): Inbox with unread highlighting, Mark Read / Mark All Read, SMS & email preferences.
My Services & Content (services, conditional): Digital downloads, subscriptions, and filterable external LMS/booking items.
Support (support): Create ticket form, ticket list, modal thread view, reply form, close/reopen controls.
Account Settings (settings): User locale & light/dark/auto glass theme switcher, admin-protected deletion/erasure request form.
Logout (wp_logout_url()): Nonce-verified session termination link in sidebar navigation.
Account REST Routes (23 routes in neora/v1, authenticated check_logged_in_permission unless noted)
GET /account/me
POST /account/profile
POST /account/avatar
POST /account/avatar/remove
POST /account/mobile/send-otp
POST /account/mobile/verify-otp
POST /account/email/send-otp
POST /account/email/confirm
POST /account/email/cancel
POST /account/security/password
POST /account/security/password/send-otp
POST /account/security/sessions/revoke
POST /account/privacy/export
POST /account/notifications/read
POST /account/notifications/preferences
GET /account/orders/(?P<id>\d+)
POST /account/addresses
POST /account/tickets
GET /account/tickets/(?P<id>\d+) (permission_callback: check_ticket_access_permission)
POST /account/tickets/(?P<id>\d+)/reply (permission_callback: check_ticket_access_permission)
POST /account/tickets/(?P<id>\d+)/status (permission_callback: check_ticket_access_permission)
POST /account/settings
POST /account/delete-request
Extensibility Filters & Action Hooks (Frontend, Auth & Account)
Filters: neora_core_frontend_design_tokens, neora_core_is_rtl, neora_core_frontend_theme, neora_core_frontend_config, neora_account_url, neora_account_tabs, neora_account_overview_cards, neora_account_notifications, neora_account_addresses_enabled, neora_account_services_enabled, neora_account_service_items, neora_otp_hourly_limit, neora_otp_daily_limit, neora_otp_global_hourly_limit, neora_otp_global_daily_limit, neora_auth_allowed_roles, neora_auth_allow_registration, neora_auth_trusted_proxies, neora_auth_trusted_proxy_headers, neora_auth_client_ip, neora_auth_ip_rate_limit_max, neora_auth_verify_ip_rate_limit_max, neora_account_mobile_user_send_limit, neora_account_mobile_user_verify_limit, neora_account_password_otp_limit, neora_account_password_fail_limit, neora_account_email_otp_limit, neora_account_email_send_limit, neora_account_email_verify_limit, neora_ticket_staff_roles, neora_wc_claim_unverified_billing_phone, neora_core_uninstall_purge_content
Actions: neora_core_enqueue_frontend_assets, neora_auth_otp_send_failed, neora_auth_mobile_changed, neora_account_profile_updated, neora_account_password_changed, neora_account_email_verification_requested, neora_account_email_updated, neora_account_settings_updated, neora_account_deletion_requested, neora_support_ticket_created
Companion Theme State (wp-content/themes/neora-theme v1.0.1)
Architecture: Responsive Ice-Glass & Pastel-Bento theme (theme.json, functions.php, inc/neora-bridge.php, inc/customizer.php, inc/template-tags.php) with full RTL/LTR logical CSS (assets/css/theme.css, assets/js/theme.js) and bundled Persian translations (languages/fa_IR.po, languages/fa_IR.l10n.php).
Templates: front-page.php (Hero, Vision Bento, Services 4-card grid, Portfolio Carousel with swipe/arrows, Modular System & KPI strip), archive-service.php, taxonomy-service_category.php, single-service.php, archive-neora_portfolio.php, taxonomy-portfolio_category.php, single-neora_portfolio.php, page-templates/template-auth.php, page-templates/template-account.php, plus index/archive/single/page/search/404/comments.
Typography & Search: Auto-loads local .woff2 fonts from assets/fonts/ (or Customizer URL override) as NeoraLocalPersian and propagates into neora-core via neora_core_frontend_design_tokens; Polylang-aware search forms preserve language across directory, subdomain, and query-param modes.
Cover Image Integration: Registers neora-card-service (720x560) and neora-card-portfolio (1120x700) image sizes, uses responsive wp_get_attachment_image() prioritizing dedicated Card Cover ID -> Featured Image -> Customizer default cover -> glass SVG/gradient fallback, and supports Framed vs Full-Bleed Service card modes + cover/contain fit controls.
Localization (i18n) & Testing Notes
Translation Catalogs Updated: languages/neora-core.pot, languages/neora-core-fa_IR.po, and languages/neora-core-fa_IR.l10n.php are synced 1-to-1 (including msgctxt context keys) across Phase 1, Phase 2, User Panel Upgrade, Security Phases A1–A4, B1–B2, C, and CPT Cover Image strings (English + Persian fa_IR).
Integration Test Suites Added / Expanded:
tests/Integration/FrontendDesignSystemTest.php (Phase 1 design tokens, FrontendAssets, UiComponents, RTL/LTR helpers)
tests/Integration/Phase2AuthAndAccountTest.php (Auth UI card/modal, UserPanelModule 23 REST routes, profile/email verification/avatar binary raster validation & attachment cleanup, user-scoped OTP mobile change with atomic locking & step-up password, password initialization OTP & session rotation, GDPR export, conditional corporate vs. commerce/LMS tabs, order ownership/URL sanitization/address email validation, notifications & prefs, support ticket dedicated CPT caps/provisioning/ownership/comment isolation, settings & privileged staff/admin deletion guard, CSS/JS asset checks, Phase C uninstall cleanup coverage, and error_log child-process stubbing)
tests/Integration/OtpManagerTest.php, tests/Integration/SmsManagerTest.php, tests/Integration/MelipayamakClientTest.php, tests/Integration/SettingsPageIntegrationTest.php, tests/Integration/AuthModuleTest.php, tests/Integration/BrandingServiceTest.php, tests/Integration/SmsSettingsTest.php, tests/Integration/WooCommerceBridgeModuleTest.php, and tests/Integration/CoverImageHelperTest.php
Verified Suite Total: OK (230 tests, 2682 assertions) — Core Security Remediation Phases (A1–A4, B1–B2, C) and CPT Cover Image integration verified.
