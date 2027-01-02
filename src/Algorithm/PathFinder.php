<?php

declare(strict_types=1);

namespace Alcaeus\Graph\Algorithm;

use Alcaeus\Graph\Edge;
use Alcaeus\Graph\Graph;
use Alcaeus\Graph\Node;
use Alcaeus\Graph\Path;
use Generator;
use InvalidArgumentException;

use function array_filter;
use function array_pop;
use function array_reverse;
use function array_values;
use function count;
use function iterator_to_array;
use function sprintf;

use const PHP_INT_MAX;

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
     * - Skips nodes from which the destination cannot be reached, and nodes from which it can only be reached through
     *   the current path, so that the time spent between two results is linear in the size of the graph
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
        [$from, $to] = $this->resolveNodes($from, $to);

        // Only complete results are cached
        return $this->pathCache[$from->id][$to->id] ??= iterator_to_array($this->depthFirstSearch($from, $to), false);
    }

    /**
     * Find paths from one node to another one at a time, in the same order as findAllPaths().
     *
     * Use this when there may be too many paths to hold in memory, or when only some of them are needed. Results are
     * not cached. The graph must not be modified while iterating.
     *
     * With a maximum length, every step of the search traverses the graph once to discard nodes that cannot reach the
     * destination in the remaining number of edges.
     *
     * @param Node<NodeDataType, EdgeDataType>|string $from      Starting node (or node ID)
     * @param Node<NodeDataType, EdgeDataType>|string $to        Destination node (or node ID)
     * @param int|null                                $maxLength Highest number of edges in a path, or null for no limit
     *
     * @return Generator<int, Path<NodeDataType, EdgeDataType>>
     *
     * @throws InvalidArgumentException if nodes don't exist, don't belong to this graph, or if they are identical,
     *                                  or if the maximum length is less than 1.
     */
    public function iteratePaths(Node|string $from, Node|string $to, ?int $maxLength = null): Generator
    {
        if ($maxLength !== null && $maxLength < 1) {
            throw new InvalidArgumentException(sprintf('Maximum path length must be at least 1, got %d', $maxLength));
        }

        [$from, $to] = $this->resolveNodes($from, $to);

        return $this->depthFirstSearch($from, $to, $maxLength);
    }

    /**
     * @param Node<NodeDataType, EdgeDataType>|string $from
     * @param Node<NodeDataType, EdgeDataType>|string $to
     *
     * @return array{Node<NodeDataType, EdgeDataType>, Node<NodeDataType, EdgeDataType>}
     */
    private function resolveNodes(Node|string $from, Node|string $to): array
    {
        if (! $from instanceof Node) {
            $from = $this->graph->getNode($from);
        } elseif (! $this->graph->contains($from)) {
            throw new InvalidArgumentException(sprintf('Node "%s" does not belong to this graph', $from->id));
        }

        if (! $to instanceof Node) {
            $to = $this->graph->getNode($to);
        } elseif (! $this->graph->contains($to)) {
            throw new InvalidArgumentException(sprintf('Node "%s" does not belong to this graph', $to->id));
        }

        if ($from === $to) {
            throw new InvalidArgumentException(sprintf('Cannot find paths from node "%s" to itself', $from->id));
        }

        return [$from, $to];
    }

    /**
     * Depth-first search to find all paths between two distinct nodes.
     *
     * The search keeps its own stack instead of recursing, so the length of a path is not limited by the call stack.
     *
     * A node stays blocked after the search leaves it without having found a path, as in Johnson's algorithm for
     * elementary cycles. It is unblocked once one of the nodes it leads to is unblocked.
     *
     * @param Node<NodeDataType, EdgeDataType> $start       Node to start from
     * @param Node<NodeDataType, EdgeDataType> $destination Target node we're trying to reach
     * @param int|null                         $maxLength   Highest number of edges in a path
     *
     * @return Generator<int, Path<NodeDataType, EdgeDataType>>
     */
    private function depthFirstSearch(Node $start, Node $destination, ?int $maxLength = null): Generator
    {
        [$outgoingEdges]     = $this->graph->getAdjacencyLists();
        $canReachDestination = $this->findNodesReaching($destination);

        // Edges of the path being built
        $currentPath = [];

        // Nodes not to enter: true for nodes on the path, false for nodes that currently lead nowhere
        $blocked = [$start->id => true];
        // For a node, the nodes to unblock along with it
        $waiting = [];

        // Unexplored edges of each node on the path
        $pending = [$this->edgesToExplore($start, $destination, $blocked, $maxLength)];
        // Deepest position on the path of a node through which a path was found, with the start node at position 0.
        // Every node up to that position leads to the destination too.
        $foundDepth = -1;

        while ($pending !== []) {
            $edge = array_pop($pending[count($pending) - 1]);

            // All edges of the last node are explored, so step back
            if ($edge === null) {
                array_pop($pending);
                $depth = count($currentPath);
                $previousEdge = array_pop($currentPath);

                // The start node is done, which ends the search
                if ($previousEdge === null) {
                    continue;
                }

                $node = $previousEdge->to;

                if ($foundDepth >= $depth) {
                    $foundDepth = $depth - 1;

                    if (isset($waiting[$node->id])) {
                        $this->unblock($node->id, $blocked, $waiting);
                    } else {
                        unset($blocked[$node->id]);
                    }

                    continue;
                }

                // Keep the node blocked until one of its successors is unblocked
                $blocked[$node->id] = false;

                foreach ($outgoingEdges[$node->id] as $outgoingEdge) {
                    $waiting[$outgoingEdge->to->id][$node->id] = $node->id;
                }

                continue;
            }

            $nextNode = $edge->to;

            // Skip nodes already on the path (cycles) and dead ends
            if (isset($blocked[$nextNode->id]) || ! isset($canReachDestination[$nextNode->id])) {
                continue;
            }

            // If we reached our destination, we found a complete path.
            // Add the new path to the list, but continue exploring other edges.
            if ($nextNode === $destination) {
                $foundDepth = count($currentPath);

                yield new Path($start, $destination, [...$currentPath, $edge]);

                continue;
            }

            // If we haven't reached the destination yet, go deeper.
            $currentPath[]          = $edge;
            $blocked[$nextNode->id] = true;
            $pending[]              = $maxLength === null
                ? array_reverse($outgoingEdges[$nextNode->id])
                : $this->edgesToExplore($nextNode, $destination, $blocked, $maxLength - count($currentPath));
        }
    }

    /**
     * The outgoing edges of a node to follow, in reverse order because they are popped off the end.
     *
     * With a limit, only the edges that lead to a path are returned. Otherwise, that is left to the blocking of nodes.
     *
     * @param Node<NodeDataType, EdgeDataType> $node
     * @param Node<NodeDataType, EdgeDataType> $destination
     * @param array<string, bool>              $blocked     Nodes on the path, including this one
     * @param int|null                         $remaining   Number of edges a path may still use
     *
     * @return list<Edge<NodeDataType, EdgeDataType>>
     */
    private function edgesToExplore(Node $node, Node $destination, array $blocked, ?int $remaining): array
    {
        $edges = array_reverse($this->graph->getOutgoingEdges($node));

        if ($remaining === null) {
            return $edges;
        }

        $reaching = $this->findNodesReaching($destination, $blocked, $remaining - 1);

        return array_values(array_filter($edges, static fn (Edge $edge) => isset($reaching[$edge->to->id])));
    }

    /**
     * Unblock a node, and every node that was waiting for it.
     *
     * @param array<string, bool>                  $blocked
     * @param array<string, array<string, string>> $waiting
     */
    private function unblock(string $id, array &$blocked, array &$waiting): void
    {
        $queue = [$id];

        while ($queue !== []) {
            $current = array_pop($queue);
            unset($blocked[$current]);

            foreach ($waiting[$current] ?? [] as $waitingId) {
                // Only nodes the search has left; nodes on the path stay blocked
                if (($blocked[$waitingId] ?? true) !== false) {
                    continue;
                }

                $queue[] = $waitingId;
            }

            unset($waiting[$current]);
        }
    }

    /**
     * Find the nodes that have a path to the destination, including the destination itself.
     *
     * @param Node<NodeDataType, EdgeDataType> $destination
     * @param array<string, bool>              $excluded    Nodes the path must not go through
     * @param int                              $maxDistance Highest number of edges to the destination
     *
     * @return array<string, true> Keyed by node ID
     */
    private function findNodesReaching(Node $destination, array $excluded = [], int $maxDistance = PHP_INT_MAX): array
    {
        $reaching = [$destination->id => true];
        $current  = [$destination];

        [, $incomingEdges] = $this->graph->getAdjacencyLists();

        // Breadth-first, one distance at a time
        for ($distance = 1; $distance <= $maxDistance && $current !== []; $distance++) {
            $next = [];

            foreach ($current as $node) {
                foreach ($incomingEdges[$node->id] as $edge) {
                    if (isset($reaching[$edge->from->id]) || isset($excluded[$edge->from->id])) {
                        continue;
                    }

                    $reaching[$edge->from->id] = true;
                    $next[]                    = $edge->from;
                }
            }

            $current = $next;
        }

        return $reaching;
    }
}
