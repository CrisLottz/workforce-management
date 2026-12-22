<?php
/**
 * Security headers, sent on every response by includes/config.php (issue #22).
 *
 * The Content Security Policy lets pages load scripts, styles, images and fonts only from this app.
 * Scripts must be files under assets/ (no inline <script> and no onclick="…" attributes), so an
 * injected tag can't run. Inline style attributes are still allowed. Images may also be data: URLs.
 * No other site may frame the app, which stops clickjacking, and forms may only post back to it.
 */
const CONTENT_SECURITY_POLICY = "default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; "
    . "script-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'; object-src 'none'";

function sendSecurityHeaders(): void
{
    if (headers_sent()) {
        return;
    }
    header('Content-Security-Policy: ' . CONTENT_SECURITY_POLICY);
    header('X-Frame-Options: DENY'); // frame-ancestors for browsers that predate it
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin'); // links to other sites (the map) don't carry the page's address
}
