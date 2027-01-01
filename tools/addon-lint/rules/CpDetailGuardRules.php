<?php

declare(strict_types=1);

namespace StatamicAddonStudio\Lint\Rules;

use StatamicAddonStudio\Lint\AbstractRule;
use StatamicAddonStudio\Lint\AddonContext;
use StatamicAddonStudio\Lint\Severity;

/**
 * The sibling of `code.cp-index-setup-guard` for the pages behind the listing.
 *
 * A GET route with a parameter (`things/{thing}/edit`) is what a bookmark or an old
 * tab hits on a database that was never migrated. With implicit model binding the
 * query runs before the method body, so only a middleware in front of
 * `SubstituteBindings` (`GuardSetup::using()`, `Setup::detailGuard()`) helps there.
 *
 * MINOR on purpose: addon CI runs with `--fail-on=major`, and this reads routes
 * statically, so a human judges the finding.
 */
final class CpDetailSetupGuardRule extends AbstractRule
{
    private const MIDDLEWARE = 'GuardSetup|detailGuard|setup-guard';

    /** Shapes of a query in a method body. */
    private const QUERY = '/\b[A-Z]\w*::(query|all|where|find\w*|firstWhere|count|latest|orderBy|with|withCount)\s*\(|\bDB::(table|select)\s*\(/';

    public function id(): string
    {
        return 'code.cp-detail-setup-guard';
    }

    public function title(): string
    {
        return 'Guard CP detail routes against an unmigrated database';
    }

    public function category(): string
    {
        return 'code';
    }

    public function severity(): string
    {
        return Severity::MINOR;
    }

    public function rationale(): string
    {
        return 'The listing shows an empty state when the tables are missing; a bookmark to the detail page '
            .'answers HTTP 500. Route model binding queries before the method body, so put '
            .'GuardSetup::using() / Setup::detailGuard() on the route.';
    }

    public function appliesTo(AddonContext $addon): bool
    {
        return $this->routeFiles($addon) !== [];
    }

    public function check(AddonContext $addon): array
    {
        $findings = [];

        foreach ($this->routeFiles($addon) as $file) {
            $source = $this->withoutComments($addon->read($file) ?? '');
            preg_match_all('/\$(\w+)\s*=\s*[^;]*(?:'.self::MIDDLEWARE.')/', $source, $vars);
            $guard = '/'.self::MIDDLEWARE.($vars[1] === [] ? '' : '|\$(?:'.implode('|', array_unique($vars[1])).')\b').'/';

            foreach ($this->getRoutes($source) as [$line, $uri, $statement, $groups]) {
                if (preg_match($guard, $groups.$statement) === 1) {
                    continue;
                }

                $problem = $this->unguardedAction($addon, $uri, $statement);

                if ($problem === null) {
                    continue;
                }

                $findings[] = $this->fail(
                    "GET {$uri} {$problem}",
                    $file,
                    $line,
                    'Put GuardSetup::using() (brand-context) or Setup::detailGuard() on the route, or call '
                    .'Setup::guard() before the first query when the method takes a plain id.'
                );
            }
        }

        return $findings;
    }

    /** @return string[] routes/cp*.php and every source file that registers utility routes. */
    private function routeFiles(AddonContext $addon): array
    {
        return array_values(array_filter($addon->phpFiles(), function (string $file) use ($addon) {
            if (preg_match('#^routes/[^/]*cp[^/]*\.php$#', $file) === 1) {
                return true;
            }

            return str_starts_with($file, 'src/') && str_contains($addon->read($file) ?? '', 'Utility::');
        }));
    }

    /**
     * Every `->get('…{…}…')` statement with the heads of the blocks around it.
     *
     * Tokenised so that a brace inside a string is not taken for a block.
     *
     * @return list<array{0:int,1:string,2:string,3:string}> line, uri, statement, enclosing heads
     */
    private function getRoutes(string $source): array
    {
        $routes = [];
        $heads = [];
        $statement = '';
        $line = 1;
        $startLine = 1;

        foreach (token_get_all($source) as $token) {
            [$id, $text] = is_array($token) ? [$token[0], $token[1]] : [null, $token];

            if ($text === '{' || $id === T_CURLY_OPEN || $id === T_DOLLAR_OPEN_CURLY_BRACES) {
                $heads[] = $statement;
                $statement = '';
            } elseif ($text === '}') {
                array_pop($heads);
                $statement = '';
            } elseif ($text === ';') {
                if (preg_match('/(?:Route::|->)get\(\s*[\'"]([^\'"]*\{[^\'"]*)[\'"]/', $statement, $match) === 1) {
                    $routes[] = [$startLine, $match[1], $statement, implode("\n", $heads)];
                }
                $statement = '';
            } else {
                if (trim($statement) === '' && trim($text) !== '') {
                    $startLine = $line;
                }
                $statement .= $text;
            }

            $line += substr_count($text, "\n");
        }

        return $routes;
    }

    /** What is wrong with the controller method behind the route, or null. */
    private function unguardedAction(AddonContext $addon, string $uri, string $statement): ?string
    {
        if (preg_match('/\[\s*\\\\?(?:\w+\\\\)*(\w+)::class\s*,\s*[\'"](\w+)[\'"]\s*\]/', $statement, $action) !== 1) {
            return null;
        }

        [, $class, $method] = $action;

        foreach ($addon->phpFiles() as $file) {
            if (! str_ends_with('/'.$file, '/'.$class.'.php') || ! str_starts_with($file, 'src/')) {
                continue;
            }

            $source = $this->withoutComments($addon->read($file) ?? '');

            $found = $this->method($source, $method);

            if ($found === null) {
                continue;
            }

            preg_match_all('/\{(\w+)\??\}/', $uri, $params);
            preg_match_all('/([A-Z]\w*)\s+\$(\w+)/', $found['args'], $typed, PREG_SET_ORDER);

            foreach ($typed as [, $type, $name]) {
                if ($type !== 'Request' && in_array($name, $params[1], true)) {
                    return "binds {$type} \${$name} before {$class}::{$method}() runs, with no setup middleware.";
                }
            }

            $query = $this->firstQuery($source, $found['body']);

            if ($query === null) {
                return null;
            }

            $guarded = preg_match('/Setup::guard\s*\(|hasTable\s*\(/', $found['body'], $check, PREG_OFFSET_CAPTURE) === 1
                && $check[0][1] < $query;

            return $guarded ? null : "queries in {$class}::{$method}() without a setup check.";
        }

        return null;
    }

    /** @return array{args: string, body: string}|null */
    private function method(string $source, string $name): ?array
    {
        $pattern = '/function\s+'.$name.'\s*\((?<args>(?:[^()]|\((?&args)\))*)\)[^{;]*(?<body>\{(?:[^{}]|(?&body))*\})/';

        return preg_match($pattern, $source, $found) === 1 ? $found : null;
    }

    /**
     * Offset of the first query in the body: written there, or one `$this->find…()`
     * helper away. A helper that reads no database (flat files) does not count.
     */
    private function firstQuery(string $source, string $body): ?int
    {
        $first = preg_match(self::QUERY, $body, $direct, PREG_OFFSET_CAPTURE) === 1 ? $direct[0][1] : null;

        preg_match_all('/\$this->(find\w*)\s*\(/', $body, $calls, PREG_OFFSET_CAPTURE);

        foreach ($calls[1] as $i => [$name]) {
            $helper = $this->method($source, $name);

            if ($helper !== null && preg_match(self::QUERY, $helper['body']) === 1) {
                $first = min($first ?? PHP_INT_MAX, $calls[0][$i][1]);
            }
        }

        return $first;
    }

    /** The source with comments blanked, line numbers kept. */
    private function withoutComments(string $source): string
    {
        $clean = '';

        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                $clean .= str_repeat("\n", substr_count($token[1], "\n"));

                continue;
            }

            $clean .= is_array($token) ? $token[1] : $token;
        }

        return $clean;
    }
}
