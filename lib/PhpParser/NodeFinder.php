<?php declare(strict_types=1);

namespace PhpParser;

use PhpParser\NodeVisitor\FindingVisitor;
use PhpParser\NodeVisitor\FirstFindingVisitor;

class NodeFinder {
    /**
     * Find all nodes satisfying a filter callback.
     *
     * @param Node|Node[] $nodes Single node or array of nodes to search in
     * @param callable $filter Filter callback: function(Node $node) : bool
     *
     * @return Node[] Found nodes satisfying the filter callback
     */
    public function find($nodes, callable $filter): array {
        if ($nodes === []) {
            return [];
        }

        if (!is_array($nodes)) {
            $nodes = [$nodes];
        }

        $visitor = new FindingVisitor($filter);

        $traverser = new NodeTraverser($visitor);
        $traverser->traverse($nodes);

        return $visitor->getFoundNodes();
    }

    /**
     * Find all nodes that are instances of a certain class.

     * @template TNode as Node
     *
     * @param Node|Node[] $nodes Single node or array of nodes to search in
     * @param class-string<TNode> $class Class name
     *
     * @return TNode[] Found nodes (all instances of $class)
     */
    public function findInstanceOf($nodes, string $class): array {
        if ($nodes === []) {
            return [];
        }

        if (!is_array($nodes)) {
            $nodes = [$nodes];
        }

        // Walk the tree directly, rather than going through a NodeTraverser and a filter callback.
        // This visits the nodes in the same order as the traverser does.
        $foundNodes = [];
        $this->findInstanceOfInArray($nodes, $class, $foundNodes);
        return $foundNodes;
    }

    /**
     * @param array<mixed> $nodes
     * @param class-string $class
     * @param Node[] $foundNodes
     */
    private function findInstanceOfInArray(array $nodes, string $class, array &$foundNodes): void {
        foreach ($nodes as $node) {
            if (!$node instanceof Node) {
                if (is_array($node)) {
                    throw new \LogicException('Invalid node structure: Contains nested arrays');
                }
                continue;
            }

            if ($node instanceof $class) {
                $foundNodes[] = $node;
            }
            $this->findInstanceOfInNode($node, $class, $foundNodes);
        }
    }

    /**
     * @param class-string $class
     * @param Node[] $foundNodes
     */
    private function findInstanceOfInNode(Node $node, string $class, array &$foundNodes): void {
        foreach ($node->getSubNodeNames() as $name) {
            $subNode = $node->$name;
            if (is_array($subNode)) {
                $this->findInstanceOfInArray($subNode, $class, $foundNodes);
            } elseif ($subNode instanceof Node) {
                if ($subNode instanceof $class) {
                    $foundNodes[] = $subNode;
                }
                $this->findInstanceOfInNode($subNode, $class, $foundNodes);
            }
        }
    }

    /**
     * Find first node satisfying a filter callback.
     *
     * @param Node|Node[] $nodes Single node or array of nodes to search in
     * @param callable $filter Filter callback: function(Node $node) : bool
     *
     * @return null|Node Found node (or null if none found)
     */
    public function findFirst($nodes, callable $filter): ?Node {
        if ($nodes === []) {
            return null;
        }

        if (!is_array($nodes)) {
            $nodes = [$nodes];
        }

        $visitor = new FirstFindingVisitor($filter);

        $traverser = new NodeTraverser($visitor);
        $traverser->traverse($nodes);

        return $visitor->getFoundNode();
    }

    /**
     * Find first node that is an instance of a certain class.
     *
     * @template TNode as Node
     *
     * @param Node|Node[] $nodes Single node or array of nodes to search in
     * @param class-string<TNode> $class Class name
     *
     * @return null|TNode Found node, which is an instance of $class (or null if none found)
     */
    public function findFirstInstanceOf($nodes, string $class): ?Node {
        return $this->findFirst($nodes, function ($node) use ($class) {
            return $node instanceof $class;
        });
    }
}
