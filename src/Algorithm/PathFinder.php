<?php

declare(strict_types=1);

namespace Alcaeus\Graph\Algorithm;

use Alcaeus\Graph\Edge;
use Alcaeus\Graph\Graph;
use Alcaeus\Graph\Node;
use Alcaeus\Graph\Path;
use InvalidArgumentException;

use function array_merge;
use function assert;
use function sprintf;

/**
 * Pathfinding algorithm using depth-first search.
 *
 * Results are cached per pair of start and destination node. The class is meant to be
 * instantiated fresh whenever the graph structure changes, which keeps the cache valid.
 *
 * @template NodeDataType
 * @template EdgeDataType
 */
final class PathFinder
{
    /**
     * Results of previous queries. Structure:
     * [fromNodeId][toNodeId] => list<Path<NodeDataType, EdgeDataType>>
     *
     * An entry always holds every path between the two nodes.
     *
     * @var array<string, array<string, list<Path<NodeDataType, EdgeDataType>>>>
     */
    private array $pathCache = [];

    /** @param Graph<NodeDataType, EdgeDataType> $graph The graph to operate on */
    public function __construct(
        private readonly Graph $graph,
    ) {
    }

    /**
     * Find all paths from one node to another using depth-first search.
     *
     * The result of each query is cached, so repeating a query does not traverse the graph again.
     *
     * Algorithm characteristics:
     * - Time complexity: O(V! * E) worst case
     * - Avoids cycles by tracking visited nodes in current path
     * - Returns all simple paths (no repeated nodes within a single path)
     *
     * @param Node<NodeDataType, EdgeDataType>|string $from Starting node (or node ID)
     * @param Node<NodeDataType, EdgeDataType>|string $to   Destination node (or node ID)
     *
     * @return list<Path<NodeDataType, EdgeDataType>> All paths from start to end node
     *
     * @throws InvalidArgumentException if nodes don't exist, don't belong to this graph, or if they are identical.
     */
    public function findAllPaths(Node|string $from, Node|string $to): array
    {
        if (! $from instanceof Node) {
            $from = $this->graph->getNode($from);
        }

        if (! $to instanceof Node) {
            $to = $this->graph->getNode($to);
        }

        // Check cache for previously computed paths
        if (isset($this->pathCache[$from->id][$to->id])) {
            return $this->pathCache[$from->id][$to->id];
        }

        // Validate nodes belong to this graph
        if ($from->graph !== $this->graph) {
            throw new InvalidArgumentException(sprintf('Node "%s" does not belong to this graph', $from->id));
        }

        if ($to->graph !== $this->graph) {
            throw new InvalidArgumentException(sprintf('Node "%s" does not belong to this graph', $to->id));
        }

        if ($from === $to) {
            throw new InvalidArgumentException(sprintf('Cannot find paths from node "%s" to itself', $from->id));
        }

        $currentPath = [];
        $visited = [];

        // Store computed paths in cache
        $this->pathCache[$from->id][$to->id] = $this->depthFirstSearch($from, $to, $currentPath, $visited);

        return $this->pathCache[$from->id][$to->id];
    }

    /**
     * Recursive depth-first search to find all paths between two nodes.
     *
     * @param Node<NodeDataType, EdgeDataType> $current     Current node being explored
     * @param Node<NodeDataType, EdgeDataType> $destination Target node we're trying to reach
     * @param list<Edge<NodeDataType, EdgeDataType>> $currentPath Edges in the current path being built
     * @param array<string, bool> $visited     Nodes visited in current path (for cycle detection)
     *
     * @return list<Path<NodeDataType, EdgeDataType>>
     */
    private function depthFirstSearch(
        Node $current,
        Node $destination,
        array $currentPath,
        array $visited,
    ): array {
        assert($current->id !== $destination->id);

        // Mark current node as visited in this path
        $visited[$current->id] = true;

        $paths = [];

        // Explore all outgoing edges from current node
        foreach ($this->graph->getOutgoingEdges($current) as $edge) {
            $nextNode = $edge->to;

            // Only continue if we haven't visited this node in the current path
            // (this prevents infinite loops in cyclic graphs)
            if (isset($visited[$nextNode->id])) {
                continue;
            }

            $newPath = [...$currentPath, $edge];

            // If we reached our destination, we found a complete path.
            // Add the new path to the list, but continue exploring other edges.
            if ($nextNode === $destination) {
                $paths[] = new Path($newPath[0]->from, $nextNode, $newPath);

                continue;
            }

            // If we haven't reached the destination yet, recurse deeper.
            $paths = array_merge($paths, $this->depthFirstSearch($nextNode, $destination, $newPath, $visited));
        }

        return $paths;
    }
}
