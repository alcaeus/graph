<?php

declare(strict_types=1);

namespace Alcaeus\Graph\Algorithm;

use Alcaeus\Graph\Graph;
use Alcaeus\Graph\Node;
use Alcaeus\Graph\Path;
use InvalidArgumentException;

use function array_pop;
use function array_reverse;
use function count;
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
     * - Returns all simple paths (no repeated nodes within a single path), in depth-first order
     * - Skips nodes from which the destination cannot be reached
     * - Time and memory grow with the number of paths, which can be factorial in the number of nodes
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

        // Validate nodes belong to this graph
        if (! $this->graph->contains($from)) {
            throw new InvalidArgumentException(sprintf('Node "%s" does not belong to this graph', $from->id));
        }

        if (! $this->graph->contains($to)) {
            throw new InvalidArgumentException(sprintf('Node "%s" does not belong to this graph', $to->id));
        }

        // Check cache for previously computed paths
        if (isset($this->pathCache[$from->id][$to->id])) {
            return $this->pathCache[$from->id][$to->id];
        }

        if ($from === $to) {
            throw new InvalidArgumentException(sprintf('Cannot find paths from node "%s" to itself', $from->id));
        }

        // Store computed paths in cache
        $this->pathCache[$from->id][$to->id] = $this->depthFirstSearch($from, $to);

        return $this->pathCache[$from->id][$to->id];
    }

    /**
     * Depth-first search to find all paths between two distinct nodes.
     *
     * The search keeps its own stack instead of recursing, so the length of a path is not limited by the call stack.
     *
     * @param Node<NodeDataType, EdgeDataType> $start       Node to start from
     * @param Node<NodeDataType, EdgeDataType> $destination Target node we're trying to reach
     *
     * @return list<Path<NodeDataType, EdgeDataType>>
     */
    private function depthFirstSearch(Node $start, Node $destination): array
    {
        $canReachDestination = $this->findNodesReaching($destination);

        $paths = [];

        // Edges of the path being built, and the nodes on it (for cycle detection)
        $currentPath = [];
        $visited     = [$start->id => true];

        // Unexplored edges of each node on the path. Edges are popped off the end, hence the reversal.
        $pending = [array_reverse($this->graph->getOutgoingEdges($start))];

        while ($pending !== []) {
            $edge = array_pop($pending[count($pending) - 1]);

            // All edges of the last node are explored, so step back
            if ($edge === null) {
                array_pop($pending);

                $previousEdge = array_pop($currentPath);
                if ($previousEdge !== null) {
                    unset($visited[$previousEdge->to->id]);
                }

                continue;
            }

            $nextNode = $edge->to;

            // Skip nodes already on the path (cycles) and dead ends
            if (isset($visited[$nextNode->id]) || ! isset($canReachDestination[$nextNode->id])) {
                continue;
            }

            // If we reached our destination, we found a complete path.
            // Add the new path to the list, but continue exploring other edges.
            if ($nextNode === $destination) {
                $paths[] = new Path($start, $destination, [...$currentPath, $edge]);

                continue;
            }

            // If we haven't reached the destination yet, go deeper.
            $currentPath[]         = $edge;
            $visited[$nextNode->id] = true;
            $pending[]             = array_reverse($this->graph->getOutgoingEdges($nextNode));
        }

        return $paths;
    }

    /**
     * Find the nodes that have a path to the destination, including the destination itself.
     *
     * @param Node<NodeDataType, EdgeDataType> $destination
     *
     * @return array<string, true> Keyed by node ID
     */
    private function findNodesReaching(Node $destination): array
    {
        $reaching = [$destination->id => true];
        $queue    = [$destination];

        while ($queue !== []) {
            foreach ($this->graph->getIncomingEdges(array_pop($queue)) as $edge) {
                if (isset($reaching[$edge->from->id])) {
                    continue;
                }

                $reaching[$edge->from->id] = true;
                $queue[]                   = $edge->from;
            }
        }

        return $reaching;
    }
}
