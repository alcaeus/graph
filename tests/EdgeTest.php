<?php

declare(strict_types=1);

namespace Alcaeus\Graph\Tests;

use Alcaeus\Graph\Edge;
use Alcaeus\Graph\Graph;
use Alcaeus\Graph\Node;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Edge::class)]
#[UsesClass(Graph::class)]
#[UsesClass(Node::class)]
class EdgeTest extends TestCase
{
    /** @var Graph<mixed, mixed> */
    private Graph $graph;
    /** @var Node<mixed, mixed> */
    private Node $node1;
    /** @var Node<mixed, mixed> */
    private Node $node2;

    protected function setUp(): void
    {
        $this->graph = new Graph();
        $this->node1 = $this->graph->addNode('node-1', 'data1');
        $this->node2 = $this->graph->addNode('node-2', 'data2');
    }

    public function testCanCreateEdgeWithData(): void
    {
        $edgeData = ['weight' => 5, 'type' => 'connection'];
        $edge = new Edge($this->node1, $this->node2, $edgeData);

        $this->assertSame($this->node1, $edge->from);
        $this->assertSame($this->node2, $edge->to);
        $this->assertSame($edgeData, $edge->data);
    }

    public function testCanCreateEdgeWithoutData(): void
    {
        $edge = new Edge($this->node1, $this->node2);

        $this->assertSame($this->node1, $edge->from);
        $this->assertSame($this->node2, $edge->to);
        $this->assertNull($edge->data);
    }

    public function testEdgeGraphPropertyReturnsFromNodeGraph(): void
    {
        $edge = new Edge($this->node1, $this->node2, 'data');

        $this->assertSame($this->graph, $edge->graph);
        $this->assertSame($this->node1->graph, $edge->graph);
    }
}
