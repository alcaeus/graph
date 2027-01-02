<?php

declare(strict_types=1);

namespace Alcaeus\Graph\Benchmarks;

use Alcaeus\Graph\Algorithm\PathFinder;
use Alcaeus\Graph\Graph;
use Generator;
use PhpBench\Attributes\BeforeMethods;
use PhpBench\Attributes\ParamProviders;
use PhpBench\Attributes\Revs;
use RuntimeException;

use function count;
use function sprintf;

/**
 * Uncached subjects create a new PathFinder for every revolution, so each one searches the graph.
 */
final class PathFinderBench
{
    /** @var Graph<mixed, mixed> */
    private Graph $graph;

    /** @var PathFinder<mixed, mixed> */
    private PathFinder $warmPathFinder;

    /** @param array{length: int} $params */
    #[BeforeMethods('setUpChain')]
    #[ParamProviders('provideChains')]
    #[Revs(5)]
    public function benchChain(array $params): void
    {
        $this->search();
    }

    /** @param array{width: int, depth: int, paths: int} $params */
    #[BeforeMethods('setUpLayered')]
    #[ParamProviders('provideLayered')]
    #[Revs(5)]
    public function benchLayered(array $params): void
    {
        $this->search();
    }

    /** @param array{size: int, paths: int} $params */
    #[BeforeMethods('setUpComplete')]
    #[ParamProviders('provideComplete')]
    public function benchComplete(array $params): void
    {
        $this->search();
    }

    /** @param array{clusterSize: int} $params */
    #[BeforeMethods('setUpDeadEnd')]
    #[ParamProviders('provideDeadEnds')]
    #[Revs(5)]
    public function benchDeadEnd(array $params): void
    {
        $this->search();
    }

    /** @param array{clusterSize: int} $params */
    #[BeforeMethods('setUpTrap')]
    #[ParamProviders('provideDeadEnds')]
    #[Revs(5)]
    public function benchTrap(array $params): void
    {
        $this->search();
    }

    #[BeforeMethods('setUpCached')]
    #[Revs(10000)]
    public function benchCachedQuery(): void
    {
        $this->warmPathFinder->findAllPaths('start', 'end');
    }

    public function provideChains(): Generator
    {
        foreach ([10, 100, 1000, 4000] as $length) {
            yield $length . ' edges' => ['length' => $length];
        }
    }

    public function provideLayered(): Generator
    {
        yield '2^8 paths' => ['width' => 2, 'depth' => 8, 'paths' => 256];
        yield '4^5 paths' => ['width' => 4, 'depth' => 5, 'paths' => 1024];
        yield '4^6 paths' => ['width' => 4, 'depth' => 6, 'paths' => 4096];
    }

    public function provideComplete(): Generator
    {
        yield '5 nodes' => ['size' => 5, 'paths' => 16];
        yield '7 nodes' => ['size' => 7, 'paths' => 326];
        yield '8 nodes' => ['size' => 8, 'paths' => 1957];
    }

    public function provideDeadEnds(): Generator
    {
        // An exhaustive search of these clusters would not finish, so this fails visibly if dead ends are explored
        yield '20 nodes' => ['clusterSize' => 20];
        yield '100 nodes' => ['clusterSize' => 100];
    }

    /** @param array{length: int} $params */
    public function setUpChain(array $params): void
    {
        $this->setUpGraph(GraphFactory::chain($params['length']), 1);
    }

    /** @param array{width: int, depth: int, paths: int} $params */
    public function setUpLayered(array $params): void
    {
        $this->setUpGraph(GraphFactory::layered($params['width'], $params['depth']), $params['paths']);
    }

    /** @param array{size: int, paths: int} $params */
    public function setUpComplete(array $params): void
    {
        $this->setUpGraph(GraphFactory::complete($params['size']), $params['paths']);
    }

    /** @param array{clusterSize: int} $params */
    public function setUpDeadEnd(array $params): void
    {
        $this->setUpGraph(GraphFactory::deadEnd($params['clusterSize']), 1);
    }

    /** @param array{clusterSize: int} $params */
    public function setUpTrap(array $params): void
    {
        $this->setUpGraph(GraphFactory::trap($params['clusterSize']), 1);
    }

    public function setUpCached(): void
    {
        $this->graph          = GraphFactory::layered(4, 5);
        $this->warmPathFinder = new PathFinder($this->graph);
        $this->warmPathFinder->findAllPaths('start', 'end');
    }

    /**
     * Rejects a wrong result before measuring, so that a broken search cannot pass as a fast one.
     *
     * @param Graph<mixed, mixed> $graph
     */
    private function setUpGraph(Graph $graph, int $expectedPaths): void
    {
        $this->graph = $graph;

        $actualPaths = count((new PathFinder($graph))->findAllPaths('start', 'end'));
        if ($actualPaths !== $expectedPaths) {
            throw new RuntimeException(sprintf('Expected %d paths, found %d', $expectedPaths, $actualPaths));
        }
    }

    private function search(): void
    {
        (new PathFinder($this->graph))->findAllPaths('start', 'end');
    }
}
