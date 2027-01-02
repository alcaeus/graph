<?php

declare(strict_types=1);

namespace Alcaeus\Graph\Tests\PathFinder;

use Alcaeus\Graph\Algorithm\PathFinder;
use Alcaeus\Graph\Edge;
use Alcaeus\Graph\Graph;
use Alcaeus\Graph\Node;
use Alcaeus\Graph\Path;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

use function array_filter;
use function array_map;
use function array_push;
use function array_values;
use function count;
use function in_array;
use function iterator_to_array;
use function microtime;
use function sort;
use function sprintf;
use function strcmp;
use function usort;

#[CoversClass(PathFinder::class)]
#[UsesClass(Edge::class)]
#[UsesClass(Graph::class)]
#[UsesClass(Node::class)]
#[UsesClass(Path::class)]
class PathFinderTest extends TestCase
{
    private Graph $graph;

    protected function setUp(): void
    {
        $this->graph = new Graph();
    }

    public function testGetPathsWithNoConnection(): void
    {
        $nodeA = $this->graph->addNode('A');
        $nodeB = $this->graph->addNode('B');

        $paths = $this->graph->getPaths($nodeA, $nodeB);

        $this->assertEmpty($paths);
    }

    public function testGetPathsFromNodeToItself(): void
    {
        $nodeA = $this->graph->addNode('A');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot find paths from node "A" to itself');

        $this->graph->getPaths($nodeA, $nodeA);
    }

    public function testGetPathsWithDirectConnection(): void
    {
        $nodeA = $this->graph->addNode('A');
        $nodeB = $this->graph->addNode('B');
        $edge = $this->graph->connect($nodeA, $nodeB, 'direct');

        $paths = $this->graph->getPaths($nodeA, $nodeB);

        $this->assertCount(1, $paths);
        $this->assertSame($nodeA, $paths[0]->start);
        $this->assertSame($nodeB, $paths[0]->end);
        $this->assertEquals(1, $paths[0]->getLength());
        $this->assertSame($edge, $paths[0]->edges[0]);
    }

    public function testGetPathsWithTwoHopPath(): void
    {
        $nodeA = $this->graph->addNode('A');
        $nodeB = $this->graph->addNode('B');
        $nodeC = $this->graph->addNode('C');

        $edge1 = $this->graph->connect($nodeA, $nodeB, 'first');
        $edge2 = $this->graph->connect($nodeB, $nodeC, 'second');

        $paths = $this->graph->getPaths($nodeA, $nodeC);

        $this->assertCount(1, $paths);
        $this->assertSame($nodeA, $paths[0]->start);
        $this->assertSame($nodeC, $paths[0]->end);
        $this->assertEquals(2, $paths[0]->getLength());
        $this->assertSame($edge1, $paths[0]->edges[0]);
        $this->assertSame($edge2, $paths[0]->edges[1]);
    }

    public function testGetPathsWithMultiplePaths(): void
    {
        // Create a diamond-shaped graph: A -> B -> D, A -> C -> D
        $nodeA = $this->graph->addNode('A');
        $nodeB = $this->graph->addNode('B');
        $nodeC = $this->graph->addNode('C');
        $nodeD = $this->graph->addNode('D');

        $this->graph->connect($nodeA, $nodeB, 'A->B');
        $this->graph->connect($nodeA, $nodeC, 'A->C');
        $this->graph->connect($nodeB, $nodeD, 'B->D');
        $this->graph->connect($nodeC, $nodeD, 'C->D');

        $paths = $this->graph->getPaths($nodeA, $nodeD);

        $this->assertCount(2, $paths);

        // Sort paths by their string representation for consistent testing
        usort($paths, static fn ($a, $b) => strcmp((string) $a, (string) $b));

        $this->assertEquals('A -> B -> D', (string) $paths[0]);
        $this->assertEquals('A -> C -> D', (string) $paths[1]);
    }

    public function testGetPathsWithCyclicGraph(): void
    {
        // Create a graph with a cycle: A -> B -> C -> A, plus A -> D
        $nodeA = $this->graph->addNode('A');
        $nodeB = $this->graph->addNode('B');
        $nodeC = $this->graph->addNode('C');
        $nodeD = $this->graph->addNode('D');

        $this->graph->connect($nodeA, $nodeB, 'A->B');
        $this->graph->connect($nodeB, $nodeC, 'B->C');
        $this->graph->connect($nodeC, $nodeA, 'C->A'); // Creates cycle
        $this->graph->connect($nodeA, $nodeD, 'A->D');

        $paths = $this->graph->getPaths($nodeA, $nodeD);

        // Should find the direct path A -> D without getting stuck in the cycle
        $this->assertCount(1, $paths);
        $this->assertEquals('A -> D', (string) $paths[0]);
    }

    public function testGetPathsWithMultipleEdgesBetweenSameNodes(): void
    {
        $nodeA = $this->graph->addNode('A');
        $nodeB = $this->graph->addNode('B');

        // Create multiple edges between the same nodes
        $edge1 = $this->graph->connect($nodeA, $nodeB, 'first');
        $edge2 = $this->graph->connect($nodeA, $nodeB, 'second');

        $paths = $this->graph->getPaths($nodeA, $nodeB);

        // Should find multiple paths, one for each edge
        $this->assertCount(2, $paths);
        $this->assertTrue($paths[0]->containsEdge($edge1) || $paths[0]->containsEdge($edge2));
        $this->assertTrue($paths[1]->containsEdge($edge1) || $paths[1]->containsEdge($edge2));
        $this->assertNotSame($paths[0]->edges[0], $paths[1]->edges[0]);
    }

    public function testGetPathsWithComplexGraph(): void
    {
        // Create a more complex graph with multiple interconnected paths
        $nodeA = $this->graph->addNode('A');
        $nodeB = $this->graph->addNode('B');
        $nodeC = $this->graph->addNode('C');
        $nodeD = $this->graph->addNode('D');
        $nodeE = $this->graph->addNode('E');

        // Create connections: A->B->E, A->C->E, A->D->E, B->D->E
        $this->graph->connect($nodeA, $nodeB, 'A->B');
        $this->graph->connect($nodeA, $nodeC, 'A->C');
        $this->graph->connect($nodeA, $nodeD, 'A->D');
        $this->graph->connect($nodeB, $nodeE, 'B->E');
        $this->graph->connect($nodeC, $nodeE, 'C->E');
        $this->graph->connect($nodeD, $nodeE, 'D->E');
        $this->graph->connect($nodeB, $nodeD, 'B->D');

        $paths = $this->graph->getPaths($nodeA, $nodeE);

        // Should find 4 paths: A->B->E, A->C->E, A->D->E, A->B->D->E
        $this->assertCount(4, $paths);

        $pathStrings = array_map(static fn ($path) => (string) $path, $paths);
        sort($pathStrings);

        $this->assertContains('A -> B -> D -> E', $pathStrings);
        $this->assertContains('A -> B -> E', $pathStrings);
        $this->assertContains('A -> C -> E', $pathStrings);
        $this->assertContains('A -> D -> E', $pathStrings);
    }

    public function testGetPathsWithStringNodeIds(): void
    {
        $nodeA = $this->graph->addNode('A');
        $nodeB = $this->graph->addNode('B');
        $this->graph->connect($nodeA, $nodeB, 'edge');

        // Test using string IDs instead of Node objects
        $paths = $this->graph->getPaths('A', 'B');

        $this->assertCount(1, $paths);
        $this->assertEquals('A -> B', (string) $paths[0]);
    }

    public function testGetPathsThrowsExceptionForNonExistentNode(): void
    {
        $nodeA = $this->graph->addNode('A');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Node with ID "B" not found');

        $this->graph->getPaths($nodeA, 'B');
    }

    public function testGetPathsThrowsExceptionForNodeFromDifferentGraph(): void
    {
        $otherGraph = new Graph();
        $nodeA = $this->graph->addNode('A');
        $nodeB = $otherGraph->addNode('B');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Node "B" does not belong to this graph');

        $this->graph->getPaths($nodeA, $nodeB);
    }

    public function testGetPathsThrowsExceptionForStartNodeFromDifferentGraph(): void
    {
        $otherGraph = new Graph();
        $nodeA = $otherGraph->addNode('A');
        $nodeB = $this->graph->addNode('B');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Node "A" does not belong to this graph');

        $this->graph->getPaths($nodeA, $nodeB);
    }

    public function testGetPathsIncludesPathsAddedAfterPreviousQuery(): void
    {
        $nodeA = $this->graph->addNode('A');
        $nodeB = $this->graph->addNode('B');
        $this->graph->connect($nodeA, $nodeB);

        $this->assertCount(1, $this->graph->getPaths($nodeA, $nodeB));

        $this->graph->connect($nodeA, $nodeB);

        $this->assertCount(2, $this->graph->getPaths($nodeA, $nodeB));
    }

    public function testGetPathsReturnsCachedPathsForRepeatedQuery(): void
    {
        $this->graph->addNode('A');
        $this->graph->addNode('B');
        $this->graph->connect('A', 'B');

        $paths = $this->graph->getPaths('A', 'B');

        $this->assertSame($paths, $this->graph->getPaths('A', 'B'));
    }

    #[TestWith(['A'], 'start node')]
    #[TestWith(['B'], 'destination node')]
    public function testGetPathsThrowsExceptionForForeignNodeSharingIdWithCachedQuery(string $foreignId): void
    {
        $nodes = ['A' => $this->graph->addNode('A'), 'B' => $this->graph->addNode('B')];
        $this->graph->connect('A', 'B');
        $this->graph->getPaths('A', 'B');

        $nodes[$foreignId] = (new Graph())->addNode($foreignId);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(sprintf('Node "%s" does not belong to this graph', $foreignId));

        $this->graph->getPaths($nodes['A'], $nodes['B']);
    }

    public function testGetPathsPerformanceWithLargeGraph(): void
    {
        // Create a linear chain of nodes to test performance
        $nodeCount = 50;
        $nodes = [];

        for ($i = 0; $i < $nodeCount; $i++) {
            $nodes[$i] = $this->graph->addNode(sprintf('node_%s', $i));
            if ($i <= 0) {
                continue;
            }

            $this->graph->connect($nodes[$i - 1], $nodes[$i], sprintf('edge_%s', $i));
        }

        $startTime = microtime(true);
        $paths = $this->graph->getPaths($nodes[0], $nodes[$nodeCount - 1]);
        $endTime = microtime(true);

        // Should find exactly one path in a linear graph
        $this->assertCount(1, $paths);
        $this->assertEquals($nodeCount - 1, $paths[0]->getLength());

        // Performance check: should complete in reasonable time (less than 1 second)
        $this->assertLessThan(1.0, $endTime - $startTime);
    }

    public function testGetPathsWithSelfLoop(): void
    {
        $nodeA = $this->graph->addNode('A');
        $nodeB = $this->graph->addNode('B');

        // Create a self-loop and a path to another node
        $this->graph->connect($nodeA, $nodeA, 'self-loop');
        $this->graph->connect($nodeA, $nodeB, 'A->B');

        $paths = $this->graph->getPaths($nodeA, $nodeB);

        // Should find the direct path, ignoring the self-loop
        $this->assertCount(1, $paths);
        $this->assertEquals('A -> B', (string) $paths[0]);
    }

    public function testGetPathsIsNotAffectedByEarlierQueryForAnotherDestination(): void
    {
        $this->addGraphWithSharedSegments();

        $this->graph->getPaths('A', 'C');

        $paths = array_map(static fn ($path) => (string) $path, $this->graph->getPaths('A', 'B'));
        sort($paths);

        $this->assertSame(['A -> B', 'A -> C -> B'], $paths);
    }

    public function testGetPathsDoesNotDuplicateCachedPathsAfterOtherQueries(): void
    {
        $this->addGraphWithSharedSegments();

        $expected = $this->graph->getPaths('A', 'B');
        $this->graph->getPaths('A', 'D');

        $this->assertSame($expected, $this->graph->getPaths('A', 'B'));
    }

    public function testGetPathsHandlesPathsLongerThanTheCallStackAllows(): void
    {
        // Deep enough to exhaust memory if each step copied the path, and far past Xdebug's default nesting limit
        $length = 10_000;

        $this->graph->addNode('0');
        for ($i = 1; $i <= $length; $i++) {
            $this->graph->addNode((string) $i);
            $this->graph->connect((string) ($i - 1), (string) $i);
        }

        $paths = $this->graph->getPaths('0', (string) $length);

        $this->assertCount(1, $paths);
        $this->assertSame($length, $paths[0]->getLength());
    }

    public function testGetPathsDoesNotExploreDeadEnds(): void
    {
        // An exhaustive search of this cluster would visit more than 10^17 paths
        $clusterSize = 20;

        $this->graph->addNode('A');
        $this->graph->addNode('B');

        for ($i = 0; $i < $clusterSize; $i++) {
            $this->graph->addNode('dead' . $i);
            $this->graph->connect('A', 'dead' . $i);

            for ($j = 0; $j < $i; $j++) {
                $this->graph->connect('dead' . $i, 'dead' . $j);
                $this->graph->connect('dead' . $j, 'dead' . $i);
            }
        }

        $this->graph->connect('A', 'B');

        $paths = array_map(static fn ($path) => (string) $path, $this->graph->getPaths('A', 'B'));

        $this->assertSame(['A -> B'], $paths);
    }

    public function testGetPathsDoesNotRepeatDeadEndsBehindTheCurrentPath(): void
    {
        // The cluster only leads to B through "hub", which is on every path that enters the cluster
        $clusterSize = 20;

        $this->graph->addNode('A');
        $this->graph->addNode('hub');
        $this->graph->addNode('B');
        $this->graph->connect('A', 'hub');
        $this->graph->connect('hub', 'B');

        for ($i = 0; $i < $clusterSize; $i++) {
            $this->graph->addNode('c' . $i);
            $this->graph->connect('hub', 'c' . $i);
            $this->graph->connect('c' . $i, 'hub');

            for ($j = 0; $j < $i; $j++) {
                $this->graph->connect('c' . $i, 'c' . $j);
                $this->graph->connect('c' . $j, 'c' . $i);
            }
        }

        $paths = array_map(static fn ($path) => (string) $path, $this->graph->getPaths('A', 'B'));

        $this->assertSame(['A -> hub -> B'], $paths);
    }

    public function testIteratePathsFindsPathsWithoutBuildingAllOfThem(): void
    {
        // A complete graph of this size has more than 10^17 paths between two of its nodes
        for ($i = 0; $i < 20; $i++) {
            $this->graph->addNode('n' . $i);
        }

        for ($i = 0; $i < 20; $i++) {
            for ($j = 0; $j < 20; $j++) {
                $this->graph->connect('n' . $i, 'n' . $j);
            }
        }

        $this->assertSame('n0 -> n1', (string) $this->graph->iteratePaths('n0', 'n1')->current());
        $this->assertCount(19, iterator_to_array($this->graph->iteratePaths('n0', 'n1', 2), false));
    }

    public function testIteratePathsWithMaximumLength(): void
    {
        $this->addGraphWithSharedSegments();

        $paths = iterator_to_array($this->graph->iteratePaths('A', 'D', 2), false);

        $this->assertSame(['A -> B -> D'], array_map(static fn ($path) => (string) $path, $paths));
    }

    #[TestWith(['A', 'A', null, 'Cannot find paths from node "A" to itself'])]
    #[TestWith(['A', 'X', null, 'Node with ID "X" not found'])]
    #[TestWith(['A', 'B', 0, 'Maximum path length must be at least 1, got 0'])]
    public function testIteratePathsRejectsInvalidArgumentsImmediately(
        string $from,
        string $to,
        ?int $maxLength,
        string $message,
    ): void {
        $this->addGraphWithSharedSegments();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $this->graph->iteratePaths($from, $to, $maxLength);
    }

    public function testGetPathsReturnsPathsInDepthFirstOrder(): void
    {
        $this->addGraphWithSharedSegments();

        $paths = array_map(static fn ($path) => (string) $path, $this->graph->getPaths('A', 'D'));

        $this->assertSame(['A -> B -> D', 'A -> C -> B -> D'], $paths);
    }

    #[TestWith([1])]
    #[TestWith([2])]
    #[TestWith([3])]
    public function testGetPathsMatchesExhaustiveSearchOnRandomGraphs(int $seed): void
    {
        $randomizer = new Randomizer(new Mt19937($seed));

        for ($run = 0; $run < 500; $run++) {
            $graph     = new Graph();
            $nodeCount = $randomizer->getInt(2, 8);
            $edgeCount = $randomizer->getInt(0, 20);

            for ($i = 0; $i < $nodeCount; $i++) {
                $graph->addNode('n' . $i);
            }

            for ($i = 0; $i < $edgeCount; $i++) {
                $graph->connect(
                    'n' . $randomizer->getInt(0, $nodeCount - 1),
                    'n' . $randomizer->getInt(0, $nodeCount - 1),
                );
            }

            $from = $graph->getNode('n0');
            $to   = $graph->getNode('n1');

            $expected = $this->searchExhaustively([], $from, $to);

            $this->assertSame($expected, array_map(static fn ($path) => $path->edges, $graph->getPaths($from, $to)));

            $maxLength = $randomizer->getInt(1, 5);
            $limited   = iterator_to_array($graph->iteratePaths($from, $to, $maxLength), false);

            $this->assertSame(
                array_values(array_filter($expected, static fn ($edges) => count($edges) <= $maxLength)),
                array_map(static fn ($path) => $path->edges, $limited),
            );
        }
    }

    /**
     * Straightforward recursive search, used as a reference for the optimised one.
     *
     * @param list<Edge> $path
     *
     * @return list<list<Edge>>
     */
    private function searchExhaustively(array $path, Node $current, Node $destination): array
    {
        $paths   = [];
        $visited = [$current, ...array_map(static fn (Edge $edge) => $edge->from, $path)];

        foreach ($current->outgoingEdges as $edge) {
            if (in_array($edge->to, $visited, true)) {
                continue;
            }

            if ($edge->to === $destination) {
                $paths[] = [...$path, $edge];

                continue;
            }

            array_push($paths, ...$this->searchExhaustively([...$path, $edge], $edge->to, $destination));
        }

        return $paths;
    }

    /** Edges: A -> B, A -> C, C -> B, B -> D */
    private function addGraphWithSharedSegments(): void
    {
        $this->graph->addNode('A');
        $this->graph->addNode('B');
        $this->graph->addNode('C');
        $this->graph->addNode('D');

        $this->graph->connect('A', 'B');
        $this->graph->connect('A', 'C');
        $this->graph->connect('C', 'B');
        $this->graph->connect('B', 'D');
    }
}
