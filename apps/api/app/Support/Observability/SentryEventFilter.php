<?php

declare(strict_types=1);

namespace App\Support\Observability;

use Sentry\Event;
use Sentry\EventHint;

/**
 * Filtro de privacidade para eventos enviados ao Sentry (WERP-036).
 *
 * Remove dados de usuário e mascara credenciais/segredos em headers,
 * query string, URL, cookies e corpo da requisição. É um método estático
 * para que o callback em config/sentry.php possa ser serializado por
 * `php artisan config:cache`.
 */
final class SentryEventFilter
{
    private const FILTERED = '[Filtered]';

    /**
     * Chaves potencialmente sensíveis (comparação case-insensitive).
     */
    private const SENSITIVE_KEY_PATTERN = '/(pass(word)?|senha|token|secret|authorization|cookie|api[_-]?key|access[_-]?key|private[_-]?key|credential)/i';

    public static function beforeSend(Event $event, ?EventHint $eventHint = null): ?Event
    {
        $request = $event->getRequest();

        if ($request !== []) {
            $event->setRequest(self::sanitizeRequest($request));
        }

        // Não envia contexto de usuário (e-mail, IP, id) mesmo que algum
        // integration tente anexá-lo.
        $event->setUser(null);

        return $event;
    }

    /**
     * @param  array<string, mixed>  $request
     * @return array<string, mixed>
     */
    public static function sanitizeRequest(array $request): array
    {
        if (isset($request['headers']) && is_array($request['headers'])) {
            $request['headers'] = self::sanitizeHeaders($request['headers']);
        }

        if (array_key_exists('cookies', $request)) {
            $request['cookies'] = [];
        }

        if (array_key_exists('data', $request)) {
            $request['data'] = self::sanitizeBody($request['data']);
        }

        if (isset($request['query_string']) && is_string($request['query_string'])) {
            $request['query_string'] = self::sanitizeQueryString($request['query_string']);
        }

        if (isset($request['url']) && is_string($request['url'])) {
            $request['url'] = self::sanitizeUrl($request['url']);
        }

        if (isset($request['env']) && is_array($request['env'])) {
            $request['env'] = self::sanitizeData($request['env']);
        }

        return $request;
    }

    /**
     * @param  array<mixed>  $headers
     * @return array<mixed>
     */
    private static function sanitizeHeaders(array $headers): array
    {
        foreach ($headers as $name => $value) {
            if (is_string($name) && self::isSensitiveKey($name)) {
                $headers[$name] = self::FILTERED;

                continue;
            }

            if (is_array($value)) {
                $headers[$name] = self::sanitizeData($value);
            }
        }

        return $headers;
    }

    private static function sanitizeBody(mixed $body): mixed
    {
        if (is_array($body)) {
            return self::sanitizeData($body);
        }

        if (is_string($body) && $body !== '') {
            $decoded = json_decode($body, true);

            if (is_array($decoded)) {
                return self::sanitizeData($decoded);
            }

            // Formulário/texto livre: não arrisca vazar credenciais.
            return self::FILTERED;
        }

        return $body;
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private static function sanitizeData(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && self::isSensitiveKey($key)) {
                $data[$key] = self::FILTERED;

                continue;
            }

            if (is_array($value)) {
                $data[$key] = self::sanitizeData($value);
            }
        }

        return $data;
    }

    private static function isSensitiveKey(string $key): bool
    {
        return preg_match(self::SENSITIVE_KEY_PATTERN, $key) === 1;
    }

    private static function sanitizeQueryString(string $queryString): string
    {
        if ($queryString === '') {
            return $queryString;
        }

        parse_str($queryString, $params);

        if (! is_array($params) || $params === []) {
            return $queryString;
        }

        return http_build_query(self::sanitizeData($params));
    }

    private static function sanitizeUrl(string $url): string
    {
        $parts = parse_url($url);

        if (! is_array($parts)) {
            return $url;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            unset($parts['user'], $parts['pass']);

            $rebuilt = ($parts['scheme'] ?? 'http').'://'.($parts['host'] ?? '');

            if (isset($parts['port'])) {
                $rebuilt .= ':'.$parts['port'];
            }

            $rebuilt .= $parts['path'] ?? '';

            if (isset($parts['query'])) {
                $rebuilt .= '?'.$parts['query'];
            }

            if (isset($parts['fragment'])) {
                $rebuilt .= '#'.$parts['fragment'];
            }

            $url = $rebuilt;
            $parts = parse_url($url) ?: $parts;
        }

        if (! isset($parts['query']) || ! is_string($parts['query'])) {
            return $url;
        }

        $sanitizedQuery = self::sanitizeQueryString($parts['query']);
        $queryPosition = strpos($url, '?');

        if ($queryPosition === false) {
            return $url;
        }

        $fragment = isset($parts['fragment']) ? '#'.$parts['fragment'] : '';
        $base = substr($url, 0, $queryPosition);

        return $base.'?'.$sanitizedQuery.$fragment;
    }
}
