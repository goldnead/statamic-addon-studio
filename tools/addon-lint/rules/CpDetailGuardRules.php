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
 * statically, so a human judges the finding. Not read: invokable controllers,
 * `Route::match`, guards or queries more than one helper deep, and queries through
 * injected services.
 */
final class CpDetailSetupGuardRule extends AbstractRule
{
    private const MIDDLEWARE = 'GuardSetup|detailGuard|setup-guard';

    private const GUARD = '/Setup::guard\s*\(|hasTable\s*\(/';

    /** Shapes of a query in a method body. Statamic's flat-file facades need no table. */
    private const QUERY = '/\b(?!(?:User|Users|StatamicUser|Entry|Collection|Asset|AssetContainer|Term|Taxonomy|Form|Site|GlobalSet|Blueprint|Fieldset|Nav|Role|UserGroup)::)[A-Z]\w*::(query|all|where|whereKey|find\w*|firstWhere|count|latest|orderBy|with|withCount)\s*\(|\bDB::(table|select)\s*\(|->(findOrFail|firstOrFail)\s*\(/';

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
            // `=(?![=>])` and no `{`: the `$path => …` of a loop is not a guard variable.
            preg_match_all('/\$(\w+)\s*=(?![=>])[^;{]*(?:'.self::MIDDLEWARE.')/', $source, $vars);
            $guard = '/'.self::MIDDLEWARE.($vars[1] === [] ? '' : '|\$(?:'.implode('|', array_unique($vars[1])).')\b').'/';

            foreach ($this->getRoutes($source) as [$line, $uri, $statement, $groups]) {
                // `function () use ($guard)` only hands the variable on, it protects nothing.
                if (preg_match($guard, preg_replace('/\buse\s*\([^)]*\)/', '', $groups.$statement)) === 1) {
                    continue;
                }

                foreach ($this->actions($statement, $groups) as [$class, $method]) {
                    $problem = $this->unguardedAction($addon, $uri, $class, $method);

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
        $interpolations = 0;
        $line = 1;
        $startLine = 1;

        foreach (token_get_all($source) as $token) {
            [$id, $text] = is_array($token) ? [$token[0], $token[1]] : [null, $token];

            if ($id === T_CURLY_OPEN || $id === T_DOLLAR_OPEN_CURLY_BRACES) {
                $interpolations++;
                $statement .= $text;
            } elseif ($text === '}' && $interpolations > 0) {
                $interpolations--;
                $statement .= $text;
            } elseif ($text === '{') {
                $heads[] = $statement;
                $statement = '';
            } elseif ($text === '}') {
                array_pop($heads);
                $statement = '';
            } elseif ($text === ';') {
                if (preg_match('/(?:Route::|->)get\(\s*[\'"]([^\'"]*)[\'"]/', $statement, $match) === 1) {
                    $groups = implode("\n", $heads);
                    // The parameter may be declared on a group: `prefix('things/{thing}')`.
                    preg_match_all('/(?:\bprefix\(|[\'"]prefix[\'"]\s*=>)\s*[\'"]([^\'"]*)[\'"]/', $groups."\n".$statement, $prefixes);
                    $uri = $prefixes[1] === [] ? $match[1] : trim(implode('/', $prefixes[1]).'/'.trim($match[1], '/'), '/');

                    if (str_contains($uri, '{')) {
                        $routes[] = [$startLine, $uri, $statement, $groups];
                    }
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

    /**
     * The controller methods behind a route: `[X::class, 'edit']`, `[$controller, 'edit']`
     * inside a loop over classes, or `'edit'` under `->controller(X::class)`.
     *
     * @return list<array{0:string,1:string}>
     */
    private function actions(string $statement, string $groups): array
    {
        if (preg_match('/\[\s*\\\\?(?:\w+\\\\)*(\w+)::class\s*,\s*[\'"](\w+)[\'"]\s*\]/', $statement, $match) === 1) {
            return [[$match[1], $match[2]]];
        }

        if (preg_match('/\[\s*\$\w+\s*,\s*[\'"](\w+)[\'"]\s*\]/', $statement, $match) === 1) {
            preg_match_all('/=>\s*\\\\?(?:\w+\\\\)*(\w+Controller)::class/', $groups, $classes);

            return array_map(fn (string $class) => [$class, $match[1]], $classes[1]);
        }

        if (preg_match('/get\(\s*[\'"][^\'"]*[\'"]\s*,\s*[\'"](\w+)[\'"]/', $statement, $match) === 1
            && preg_match_all('/(?:->|::)controller\(\s*\\\\?(?:\w+\\\\)*(\w+)::class/', $groups, $classes) > 0) {
            return [[end($classes[1]), $match[1]]];
        }

        return [];
    }

    /** What is wrong with the controller method behind the route, or null. */
    private function unguardedAction(AddonContext $addon, string $uri, string $class, string $method): ?string
    {
        $family = $this->family($addon, $class);
        $found = $this->method($family, $method);

        if ($found === null) {
            return null;
        }

        preg_match_all('/\{(\w+)\??\}/', $uri, $params);
        preg_match_all('/([A-Z]\w*)\s+\$(\w+)/', $found['args'], $typed, PREG_SET_ORDER);

        foreach ($typed as [, $type, $name]) {
            if ($type !== 'Request' && in_array($name, $params[1], true)) {
                return "binds {$type} \${$name} before {$class}::{$method}() runs, with no setup middleware.";
            }
        }

        [$guard, $query] = $this->firstGuardAndQuery($family, $found['body']);

        return $query === null || ($guard !== null && $guard < $query)
            ? null
            : "queries in {$class}::{$method}() without a setup check.";
    }

    /** The class file first, then the files of its traits and its parent. */
    private function family(AddonContext $addon, string $class): string
    {
        $files = [];

        foreach ($addon->phpFiles() as $file) {
            if (str_starts_with($file, 'src/')) {
                $files[basename($file, '.php')][] = $file;
            }
        }

        $own = implode("\n", array_map(fn (string $f) => $this->withoutComments($addon->read($f) ?? ''), $files[$class] ?? []));
        preg_match_all('/\b(?:use|extends)\s+([\w\\\\][\w\\\\, ]*)/', $own, $names);

        foreach ($names[1] as $list) {
            foreach (explode(',', $list) as $name) {
                $base = basename(str_replace('\\', '/', trim($name)));

                foreach ($base === $class ? [] : ($files[$base] ?? []) as $file) {
                    $own .= "\n?>".$this->withoutComments($addon->read($file) ?? '');
                }
            }
        }

        return $own;
    }

    /**
     * Parameter list and body of a method, counted over tokens so that a brace in
     * a string closes nothing and a long method hits no regex limit.
     *
     * @return array{args: string, body: string}|null
     */
    private function method(string $source, string $name): ?array
    {
        $state = 'seek';
        $args = $body = '';
        $depth = 0;

        foreach (token_get_all($source) as $token) {
            [$id, $text] = is_array($token) ? [$token[0], $token[1]] : [null, $token];

            if ($state === 'seek') {
                $state = $id === T_FUNCTION ? 'name' : 'seek';
            } elseif ($state === 'name') {
                if ($id !== T_WHITESPACE && $text !== '&') {
                    $state = $text === $name ? 'args' : ($id === T_FUNCTION ? 'name' : 'seek');
                }
            } elseif ($state === 'args') {
                $depth += ($text === '(') - ($text === ')');
                $args .= $text;
                if ($text === ')' && $depth === 0) {
                    $state = 'open';
                }
            } elseif ($state === 'open' && $text === ';') {
                [$state, $args] = ['seek', ''];
            } else {
                if ($text === '{' || $id === T_CURLY_OPEN || $id === T_DOLLAR_OPEN_CURLY_BRACES) {
                    $state = 'body';
                    $depth++;
                }
                if ($state === 'body') {
                    $body .= $text;
                    if ($text === '}' && --$depth === 0) {
                        return ['args' => $args, 'body' => $body];
                    }
                }
            }
        }

        return null;
    }

    /**
     * Offsets of the first setup check and the first query in the body, each written
     * there or one `$this->x()` helper away.
     *
     * @return array{0: ?int, 1: ?int}
     */
    private function firstGuardAndQuery(string $family, string $body): array
    {
        $guard = preg_match(self::GUARD, $body, $m, PREG_OFFSET_CAPTURE) === 1 ? $m[0][1] : null;
        $query = preg_match(self::QUERY, $body, $m, PREG_OFFSET_CAPTURE) === 1 ? $m[0][1] : null;

        preg_match_all('/\$this->(\w+)\s*\(/', $body, $calls, PREG_OFFSET_CAPTURE);

        foreach ($calls[1] as $i => [$name]) {
            $helper = $this->method($family, $name);
            $offset = $calls[0][$i][1];

            if ($helper === null) {
                continue;
            }

            if (preg_match(self::GUARD, $helper['body']) === 1) {
                $guard = min($guard ?? PHP_INT_MAX, $offset);
            } elseif (preg_match(self::QUERY, $helper['body']) === 1) {
                $query = min($query ?? PHP_INT_MAX, $offset);
            }
        }

        return [$guard, $query];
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
