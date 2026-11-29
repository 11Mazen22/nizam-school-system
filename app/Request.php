<?php

declare(strict_types=1);

namespace App;

/**
 * Nizam -- request wrapper. Deliberately thin: a typed way to read the
 * current request's method/path/input without controllers touching PHP's
 * superglobals directly (§C: front controller / router foundation).
 */
final class Request
{
    private string $method;
    private string $path;
    /** @var array<string,mixed> */
    private array $body;
    /** @var array<string,mixed> */
    private array $query;
    /** @var array<string,string> */
    private array $routeParams = [];

    public function __construct()
    {
        $this->method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $rawPath = (string) parse_url($uri, PHP_URL_PATH);
        // Routes are registered as plain literal strings (e.g. "/dashboard"),
        // so a percent-encoded request for the same resource (e.g.
        // "/dash%62oard") must be decoded before matching or it 404s despite
        // being a valid request for a route that exists.
        $this->path = rtrim(rawurldecode($rawPath), '/') ?: '/';
        $this->body = $_POST;
        $this->query = $_GET;
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    /**
     * The host the browser used, or an empty string when absent. Callers that
     * build an absolute URL (the recovery-console kit) validate this value;
     * controllers must not read $_SERVER for it directly.
     */
    public function host(): string
    {
        return is_string($_SERVER['HTTP_HOST'] ?? null) ? (string) $_SERVER['HTTP_HOST'] : '';
    }

    /** Whether the current request arrived over HTTPS or through a TLS proxy. */
    public function isSecure(): bool
    {
        $https = $_SERVER['HTTPS'] ?? '';
        if (is_string($https) && $https !== '' && $https !== 'off') {
            return true;
        }

        return (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';
    }

    /**
     * A request header, or null when absent.
     *
     * PHP exposes headers as HTTP_* server vars; Content-Type and
     * Content-Length are the two exceptions. Apache commonly strips the
     * Authorization header unless a vhost maps it, so the REDIRECT_ and
     * apache_request_headers() fallbacks keep bearer-token endpoints working
     * on a plain XAMPP install. This method was missing entirely, which made
     * every /scheduled/* cron endpoint fatal on its first line.
     */
    public function header(string $name): ?string
    {
        $key = strtoupper(str_replace('-', '_', $name));
        $serverKey = in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true) ? $key : 'HTTP_' . $key;
        $value = $_SERVER[$serverKey] ?? null;

        if (($value === null || $value === '') && $key === 'AUTHORIZATION') {
            $value = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null;
            if (($value === null || $value === '') && function_exists('apache_request_headers')) {
                foreach (apache_request_headers() as $headerName => $headerValue) {
                    if (strcasecmp($headerName, $name) === 0) {
                        $value = $headerValue;
                        break;
                    }
                }
            }
        }

        return $value === null || $value === '' ? null : (string) $value;
    }

    /**
     * POST body only -- deliberately does NOT fall back to the query string.
     * Every current caller (form fields, the CSRF token) is security- or
     * correctness-sensitive precisely because it must not be satisfiable via
     * a GET parameter (a CSRF token in a URL leaks through history/Referer/
     * server logs; a form field silently accepting `?field=` alongside a
     * missing POST value is a class of bug waiting to happen once Phase 6
     * adds more forms). A single merged accessor existed here originally and
     * was removed rather than kept "for convenience" once review showed
     * every real call site actually wanted one specific source, never both.
     */
    /**
     * $default is deliberately `mixed`, not `?string`. Callers legitimately
     * pass the type they are about to cast to -- 0.0 for an amount, 30 for a
     * bus capacity, false for a checkbox -- and a request field itself is
     * always a string, so the fallback is stringified on the way out.
     * Found live: the strict `?string` default made POST /finance/invoices,
     * /finance/invoices/{id}/payments, /transport, /library and the guardian
     * link raise TypeError and return 500 on their primary write path.
     */
    public function post(string $key, mixed $default = null): ?string
    {
        $value = $this->body[$key] ?? null;
        if (is_string($value)) {
            return trim($value);
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        if ($default === null) {
            return null;
        }
        return is_scalar($default) ? (string) $default : null;
    }

    /** Query string only -- e.g. the /lang switch, which is a GET-only concern by nature. */
    public function query(string $key, ?string $default = null): ?string
    {
        $value = $this->query[$key] ?? $default;
        return is_string($value) ? trim($value) : $default;
    }

    /**
     * Every scalar query-string parameter, trimmed. Used by screens that pass
     * the current filter set through to a printer or export rather than naming
     * each key. Nested arrays are dropped for the same reason postArray()
     * drops them: an unexpected array must never reach a repository binding.
     *
     * @return array<string,string>
     */
    public function queryAll(): array
    {
        $params = [];
        foreach ($this->query as $name => $value) {
            if (is_string($value)) {
                $params[(string) $name] = trim($value);
            } elseif (is_numeric($value)) {
                $params[(string) $name] = (string) $value;
            }
        }

        return $params;
    }

    /**
     * POST body only, for a multi-select field submitted as key[] (e.g.
     * teacher qualifications, §E Teachers module). Every element is coerced
     * to a plain string -- a malicious client sending a nested array per
     * element (key[][]=x) collapses to that element being dropped rather
     * than an unexpected array reaching a repository's bind parameters.
     *
     * @return string[]
     */
    public function postArray(string $key): array
    {
        $value = $this->body[$key] ?? [];
        if (!is_array($value)) {
            return [];
        }
        return array_values(array_filter(array_map(
            static fn (mixed $v): ?string => is_string($v) || is_numeric($v) ? (string) $v : null,
            $value
        ), static fn (?string $v): bool => $v !== null));
    }

    /**
     * POST body only, for a per-row field submitted as key[rowId] (e.g. the
     * Promotion Preview form's one action/class_id choice per enrollment
     * row). Every value is coerced to a plain string with the same
     * one-level-only discipline as postArray() -- a nested value collapses
     * to being dropped, never passed through as an array.
     *
     * @return array<string,string>
     */
    public function postMap(string $key): array
    {
        $value = $this->body[$key] ?? [];
        if (!is_array($value)) {
            return [];
        }
        $result = [];
        foreach ($value as $rowKey => $v) {
            if ((is_string($rowKey) || is_int($rowKey)) && (is_string($v) || is_numeric($v))) {
                $result[(string) $rowKey] = (string) $v;
            }
        }
        return $result;
    }

    /**
     * POST body only, for a two-level field submitted as key[rowId][columnId]
     * (the rubric observation sheet's per-student, per-criterion level). Values
     * are coerced to strings; anything deeper than two levels is dropped rather
     * than passed through to a repository.
     *
     * @return array<string,array<string,string>>
     */
    public function postNested(string $key): array
    {
        $value = $this->body[$key] ?? [];
        if (!is_array($value)) {
            return [];
        }
        $result = [];
        foreach ($value as $rowKey => $columns) {
            if (!(is_string($rowKey) || is_int($rowKey)) || !is_array($columns)) {
                continue;
            }
            foreach ($columns as $columnKey => $cell) {
                if ((is_string($columnKey) || is_int($columnKey)) && (is_string($cell) || is_numeric($cell))) {
                    $result[(string) $rowKey][(string) $columnKey] = (string) $cell;
                }
            }
        }

        return $result;
    }

    public function ip(): string
    {
        // Forwarded addresses are attacker-controlled on an ordinary direct
        // deployment, so trust them only when the operator explicitly says a
        // known edge proxy is the sole public ingress (Railway sets
        // TRUST_PROXY_HEADERS=1 in the production environment). Railway's
        // X-Forwarded-For order is client, proxies; the first valid address is
        // the originating client. This keeps login throttling/audit records
        // per person instead of treating every user as one shared edge IP.
        if (getenv('TRUST_PROXY_HEADERS') === '1') {
            $forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
            foreach (explode(',', (string) $forwarded) as $candidate) {
                $candidate = trim($candidate);
                if (filter_var($candidate, FILTER_VALIDATE_IP) !== false) {
                    return $candidate;
                }
            }
        }

        $remote = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        return filter_var($remote, FILTER_VALIDATE_IP) !== false ? (string) $remote : '0.0.0.0';
    }

    /**
     * One $_FILES[...] entry, e.g. an uploaded photo/logo -- null if the
     * field wasn't part of this submission at all (a normal, non-error case:
     * an edit form's photo field is optional on every save). Callers that
     * need to distinguish "no field" from "field present but no file chosen"
     * check the array's own 'error' key (UPLOAD_ERR_NO_FILE) themselves --
     * both are legitimate "nothing to do" outcomes here, so this stays a
     * plain passthrough rather than collapsing them.
     *
     * @return array{name:string,type:string,tmp_name:string,error:int,size:int}|null
     */
    public function file(string $key): ?array
    {
        $value = $_FILES[$key] ?? null;
        return is_array($value) ? $value : null;
    }

    /**
     * Set by Router after a pattern match (e.g. "/students/{id}/edit") --
     * Phase 6's per-record routes, anticipated but not built by Phase 4/5's
     * router (its own docblock said as much). Deliberately stored on Request
     * rather than passed as an extra controller-method argument: every
     * existing Phase 4/5 controller method already takes just (Request) and
     * this keeps all of them compiling unchanged instead of a mechanical
     * signature edit across files this phase has no other reason to touch.
     *
     * @param array<string,string> $params
     */
    public function setRouteParams(array $params): void
    {
        $this->routeParams = $params;
    }

    /** A route param is always a validated \d+ segment (see Router::match()) -- safe to cast. */
    public function paramInt(string $key): ?int
    {
        return isset($this->routeParams[$key]) ? (int) $this->routeParams[$key] : null;
    }

    /** Phase 7's non-numeric route params ("{key}", "{format}") -- already constrained to [a-z0-9_-]+ by Router::match(), never arbitrary. */
    public function paramString(string $key): ?string
    {
        return $this->routeParams[$key] ?? null;
    }
}
