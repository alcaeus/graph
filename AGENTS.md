# AGENTS.md

`alcaeus/graph` is an experimental PHP library for directed graphs, with pathfinding and result caching. The API may
change between versions. See `README.md` for usage.

## Setup

- PHP 8.4 or higher (CI runs 8.4, 8.5 and 8.6). Do not use syntax or functions that are unavailable in 8.4.
- Install dependencies with `composer install`. `composer.lock` is not committed.

## Commands

| Task | Command |
|---|---|
| Run tests | `vendor/bin/phpunit` |
| Run one test | `vendor/bin/phpunit --filter testName` |
| Coverage (needs pcov or Xdebug) | `XDEBUG_MODE=coverage vendor/bin/phpunit --coverage-text` |
| Run benchmarks | `vendor/bin/phpbench run --report=aggregate` |
| Static analysis | `vendor/bin/phpstan analyse` |
| Check code style | `vendor/bin/phpcs` |
| Fix code style | `vendor/bin/phpcbf` |

Tests, PHPStan, phpcs and benchmarks each have a workflow in `.github/workflows/`, run for pull requests and pushes to
`main`. All four must pass. The benchmark job fails on errors and wrong results, not on slower timings. PHP and Composer setup is shared in `.github/actions/setup`. Coverage is uploaded to Codecov.

## Layout

- `src/Graph.php`: owns the nodes and the incoming and outgoing edge lists.
- `src/Node.php`, `src/Edge.php`: graph elements with optional data.
- `src/Path.php`: readonly value object for a sequence of edges; the constructor validates continuity.
- `src/Algorithm/PathFinder.php`: depth-first search for all simple paths.
- `benchmarks/`: PHPBench benchmarks, namespace `Alcaeus\Graph\Benchmarks`. See `README.md` for comparing runs.
- `tests/`: PHPUnit tests. `PathFinder` tests are in `tests/PathFinder/`.

The namespace is `Alcaeus\Graph` (`src/`), and `Alcaeus\Graph\Tests` for `tests/` (PSR-4).

## Design

- Algorithms are separate classes in `src/Algorithm/`. `Graph` creates them lazily.
- Cache invalidation works by discarding the algorithm instance: any method that changes the graph structure must call
  `Graph::clearCache()`, and a new algorithm class must be reset there too.
- A `PathFinder` cache entry holds every path between its two nodes. Never cache partial results. `iteratePaths()` does
  not use the cache.
- Nodes belong to one graph. Check ownership of `Node` arguments before using them, including before returning cached
  results, since node IDs can repeat across graphs.
- `getPaths()` throws `InvalidArgumentException` for unknown nodes, nodes of another graph, and identical start and
  destination nodes.

## Code style

- phpcs applies the Doctrine Coding Standard (with a few sniffs disabled in `phpcs.xml`) to `src/`, `tests/` and `benchmarks/`.
- PHPStan runs at level 10 on `src/`, `tests/` and `benchmarks/`.
- Classes in `src/` are `final`, and all PHP files declare `strict_types=1`.
- Generics are declared in PHPDoc as `@template NodeDataType` and `@template EdgeDataType`; carry them through new types.
- Keep `// phpcs:disable` and `// phpcs:enable` comments around property hooks, as in `src/Edge.php`.

## Testing

- Every test class declares `#[CoversClass]`, plus `#[UsesClass]` for other library classes it executes. PHPUnit is
  configured to require coverage metadata and to fail on risky tests and warnings.
- Import functions used in test files with `use function` statements at the top of the file.

## Documentation

Update `README.md` when the public API or its behaviour changes.
