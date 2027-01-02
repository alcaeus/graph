<?php

declare(strict_types=1);

namespace Alcaeus\Graph\Benchmarks;

use Alcaeus\Graph\Graph;

use function array_map;
use function range;

/**
 * Builds the graph shapes used by the benchmarks.
 *
 * Every graph has a node "start" and a node "end" to search between.
 */
final class GraphFactory
{
    /**
     * A single path of the given number of edges.
     *
     * @return Graph<mixed, mixed>
     */
    public static function chain(int $length): Graph
    {
        $graph    = new Graph();
        $previous = $graph->addNode('start');

        for ($i = 1; $i < $length; $i++) {
            $node = $graph->addNode('n' . $i);
            $graph->connect($previous, $node);
            $previous = $node;
        }

        $graph->connect($previous, $graph->addNode('end'));

        return $graph;
    }

    /**
     * Fully connected consecutive layers, giving width ** depth paths.
     *
     * @return Graph<mixed, mixed>
     */
    public static function layered(int $width, int $depth): Graph
    {
        $graph    = new Graph();
        $previous = [$graph->addNode('start')];

        for ($layer = 0; $layer < $depth; $layer++) {
            $current = array_map(
                static fn (int $i) => $graph->addNode('n' . $layer . '_' . $i),
                range(1, $width),
            );

            foreach ($previous as $from) {
                foreach ($current as $to) {
                    $graph->connect($from, $to);
                }
            }

            $previous = $current;
        }

        $end = $graph->addNode('end');
        foreach ($previous as $from) {
            $graph->connect($from, $end);
        }

        return $graph;
    }

    /**
     * Every node connected to every other node. "start" and "end" are two of the nodes.
     *
     * @return Graph<mixed, mixed>
     */
    public static function complete(int $size): Graph
    {
        $graph = new Graph();
        $nodes = [$graph->addNode('start'), $graph->addNode('end')];

        for ($i = 2; $i < $size; $i++) {
            $nodes[] = $graph->addNode('n' . $i);
        }

        foreach ($nodes as $from) {
            foreach ($nodes as $to) {
                if ($from === $to) {
                    continue;
                }

                $graph->connect($from, $to);
            }
        }

        return $graph;
    }

    /**
     * A direct edge from "start" to "end", plus a fully connected cluster that is reachable from "start" but does not
     * lead to "end".
     *
     * @return Graph<mixed, mixed>
     */
    public static function deadEnd(int $clusterSize): Graph
    {
        $graph = new Graph();
        $start = $graph->addNode('start');

        $cluster = [];
        for ($i = 0; $i < $clusterSize; $i++) {
            $cluster[] = $node = $graph->addNode('n' . $i);
            $graph->connect($start, $node);
        }

        foreach ($cluster as $from) {
            foreach ($cluster as $to) {
                if ($from === $to) {
                    continue;
                }

                $graph->connect($from, $to);
            }
        }

        $graph->connect($start, $graph->addNode('end'));

        return $graph;
    }

    /**
     * A single path through "hub", plus a fully connected cluster that only leads to "end" back through "hub".
     *
     * @return Graph<mixed, mixed>
     */
    public static function trap(int $clusterSize): Graph
    {
        $graph = new Graph();
        $start = $graph->addNode('start');
        $hub   = $graph->addNode('hub');
        $graph->connect($start, $hub);
        $graph->connect($hub, $graph->addNode('end'));

        $cluster = [];
        for ($i = 0; $i < $clusterSize; $i++) {
            $cluster[] = $node = $graph->addNode('n' . $i);
            $graph->connect($hub, $node);
            $graph->connect($node, $hub);
        }

        foreach ($cluster as $from) {
            foreach ($cluster as $to) {
                if ($from === $to) {
                    continue;
                }

                $graph->connect($from, $to);
            }
        }

        return $graph;
    }
}
