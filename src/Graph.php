<?php

declare(strict_types=1);

namespace Alcaeus\Graph;

use Alcaeus\Graph\Algorithm\PathFinder;
use Generator;
use InvalidArgumentException;
use LogicException;

use function is_string;
use function sprintf;

/**
 * @template NodeDataType
 * @template EdgeDataType
 */
final class Graph
{
    /** @var array<string, Node<NodeDataType, EdgeDataType>> */
    private array $nodes = [];

    /** @var array<string, list<Edge<NodeDataType, EdgeDataType>>> */
    private array $outgoingEdges = [];

    /** @var array<string, list<Edge<NodeDataType, EdgeDataType>>> */
    private array $incomingEdges = [];

    /**
     * PathFinder algorithm instance for this graph.
     *
     * This is lazily instantiated and recreated whenever the graph structure changes
     * to ensure algorithm caches remain valid and consistent with the current graph state.
     *
     * @var PathFinder<NodeDataType, EdgeDataType>|null
     */
    private ?PathFinder $pathFinder = null;

    /**
     * Nodes and edges refer to their graph, so a copy would still point to the original.
     *
     * @throws LogicException always.
     */
    public function __clone()
    {
        throw new LogicException('Cloning a graph is not supported');
    }

    /**
     * @param NodeDataType $data
     *
     * @return Node<NodeDataType, EdgeDataType>
     */
    public function addNode(string $id, mixed $data = null): Node
    {
        if ($this->hasNode($id)) {
            throw new InvalidArgumentException(sprintf('Node with ID "%s" already exists', $id));
        }

        // Clear cache since graph structure is changing
        $this->clearCache();

        $this->nodes[$id] = new Node($this, $id, $data);
        $this->incomingEdges[$id] = [];
        $this->outgoingEdges[$id] = [];

        return $this->nodes[$id];
    }

    /** @return Node<NodeDataType, EdgeDataType> */
    public function getNode(string $id): Node
    {
        return $this->nodes[$id] ?? throw new InvalidArgumentException(sprintf('Node with ID "%s" not found', $id));
    }

    public function hasNode(string $id): bool
    {
        return isset($this->nodes[$id]);
    }

    /**
     * Whether this node is part of this graph. Another node with the same ID does not count.
     *
     * @param Node<NodeDataType, EdgeDataType> $node
     */
    public function contains(Node $node): bool
    {
        return ($this->nodes[$node->id] ?? null) === $node;
    }

    /**
     * @param Node<NodeDataType, EdgeDataType>|string $from
     * @param Node<NodeDataType, EdgeDataType>|string $to
     * @param EdgeDataType $data
     *
     * @return Edge<NodeDataType, EdgeDataType>
     */
    public function connect(Node|string $from, Node|string $to, mixed $data = null): Edge
    {
        if (is_string($from)) {
            $from = $this->getNode($from);
        } else {
            $this->assertContains($from);
        }

        if (is_string($to)) {
            $to = $this->getNode($to);
        } else {
            $this->assertContains($to);
        }

        // Clear cache since graph structure is changing
        $this->clearCache();

        $edge = new Edge($from, $to, $data);
        $this->outgoingEdges[$from->id][] = $edge;
        $this->incomingEdges[$to->id][] = $edge;

        return $edge;
    }

    /**
     * @param Node<NodeDataType, EdgeDataType> $node
     *
     * @return list<Edge<NodeDataType, EdgeDataType>>
     *
     * @throws InvalidArgumentException if the node doesn't belong to this graph.
     */
    public function getIncomingEdges(Node $node): array
    {
        $this->assertContains($node);

        return $this->incomingEdges[$node->id];
    }

    /**
     * @param Node<NodeDataType, EdgeDataType> $node
     *
     * @return list<Edge<NodeDataType, EdgeDataType>>
     *
     * @throws InvalidArgumentException if the node doesn't belong to this graph.
     */
    public function getOutgoingEdges(Node $node): array
    {
        $this->assertContains($node);

        return $this->outgoingEdges[$node->id];
    }

    /**
     * @param Node<NodeDataType, EdgeDataType> $node
     *
     * @throws InvalidArgumentException if the node doesn't belong to this graph.
     */
    private function assertContains(Node $node): void
    {
        if (! $this->contains($node)) {
            throw new InvalidArgumentException(sprintf('Node "%s" does not belong to this graph', $node->id));
        }
    }

    /**
     * The edge lists, keyed by node ID.
     *
     * For algorithms, which only reach nodes of this graph and so can skip the ownership check for each of them.
     *
     * @internal
     *
     * @return array{
     *     array<string, list<Edge<NodeDataType, EdgeDataType>>>,
     *     array<string, list<Edge<NodeDataType, EdgeDataType>>>,
     * } Outgoing and incoming edges
     */
    public function getAdjacencyLists(): array
    {
        return [$this->outgoingEdges, $this->incomingEdges];
    }

    /**
     * Clear all path computation caches.
     *
     * This method is called whenever the graph structure changes (nodes or edges added)
     * to ensure cached results remain valid. While this invalidates all cached data,
     * it's necessary to maintain correctness as new nodes/edges can create new paths
     * or make previously unreachable nodes accessible.
     */
    private function clearCache(): void
    {
        $this->pathFinder = null;
    }

    /**
     * Find all paths from one node to another using optimized depth-first search.
     *
     * @param Node<NodeDataType, EdgeDataType>|string $from Starting node (or node ID)
     * @param Node<NodeDataType, EdgeDataType>|string $to   Destination node (or node ID)
     *
     * @return list<Path<NodeDataType, EdgeDataType>> All paths from start to end node
     *
     * @throws InvalidArgumentException if nodes don't exist or don't belong to this graph.
     */
    public function getPaths(Node|string $from, Node|string $to): array
    {
        $this->pathFinder ??= new PathFinder($this);

        return $this->pathFinder->findAllPaths($from, $to);
    }

    /**
     * Find paths from one node to another one at a time, optionally limited in length.
     *
     * @see PathFinder::iteratePaths()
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
        $this->pathFinder ??= new PathFinder($this);

        return $this->pathFinder->iteratePaths($from, $to, $maxLength);
    }
}
