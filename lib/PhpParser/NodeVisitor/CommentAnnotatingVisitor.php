<?php declare(strict_types=1);

namespace PhpParser\NodeVisitor;

use PhpParser\Comment;
use PhpParser\Node;
use PhpParser\NodeVisitorAbstract;
use PhpParser\Token;

class CommentAnnotatingVisitor extends NodeVisitorAbstract {
    /** @var int Last seen token start position */
    private int $pos = 0;
    /** @var Token[] Token array */
    private array $tokens;
    /** @var list<int> Token positions of comments */
    private array $commentPositions = [];

    /**
     * Create a comment annotation visitor.
     *
     * @param Token[] $tokens Token array
     * @param list<int>|null $commentPositions Precomputed comment positions, if available
     */
    public function __construct(array $tokens, ?array $commentPositions = null) {
        $this->tokens = $tokens;
        if ($commentPositions !== null) {
            $this->commentPositions = $commentPositions;
            return;
        }

        // Collect positions of comments. We use this to avoid traversing parts of the AST where
        // there are no comments.
        foreach ($tokens as $i => $token) {
            $id = $token->id;
            if ($id === \T_COMMENT || $id === \T_DOC_COMMENT) {
                $this->commentPositions[] = $i;
            }
        }
    }

    /**
     * Visit only subtrees containing comments, without copying or replacing child arrays.
     *
     * @internal
     * @param mixed[] $nodes
     * @return bool Whether there are more comments to process
     */
    public function annotate(array $nodes): bool {
        foreach ($nodes as $node) {
            if ($node instanceof Node && !$this->visit($node)) {
                return false;
            }
        }
        return true;
    }

    /** Returns false once all comments have been processed. */
    private function visit(Node $node): bool {
        $result = $this->enterNode($node);
        if ($result !== null) {
            return $result !== self::STOP_TRAVERSAL;
        }

        foreach ($node->getSubNodeNames() as $name) {
            $child = $node->$name;
            if ($child instanceof Node) {
                if (!$this->visit($child)) {
                    return false;
                }
            } elseif (\is_array($child) && !$this->annotate($child)) {
                return false;
            }
        }
        return true;
    }

    public function enterNode(Node $node) {
        $nextCommentPos = current($this->commentPositions);
        if ($nextCommentPos === false) {
            // No more comments.
            return self::STOP_TRAVERSAL;
        }

        $oldPos = $this->pos;
        $this->pos = $pos = $node->getStartTokenPos();
        if ($nextCommentPos > $oldPos && $nextCommentPos < $pos) {
            $comments = [];
            while (--$pos >= $oldPos) {
                $token = $this->tokens[$pos];
                if ($token->id === \T_DOC_COMMENT) {
                    $comments[] = new Comment\Doc(
                        $token->text, $token->line, $token->pos, $pos,
                        $token->getEndLine(), $token->getEndPos() - 1, $pos);
                    continue;
                }
                if ($token->id === \T_COMMENT) {
                    $comments[] = new Comment(
                        $token->text, $token->line, $token->pos, $pos,
                        $token->getEndLine(), $token->getEndPos() - 1, $pos);
                    continue;
                }
                if ($token->id !== \T_WHITESPACE) {
                    break;
                }
            }
            if (!empty($comments)) {
                $node->setAttribute('comments', array_reverse($comments));
            }

            do {
                $nextCommentPos = next($this->commentPositions);
            } while ($nextCommentPos !== false && $nextCommentPos < $this->pos);
        }

        $endPos = $node->getEndTokenPos();
        if ($nextCommentPos > $endPos) {
            // Skip children if there are no comments located inside this node.
            $this->pos = $endPos;
            return self::DONT_TRAVERSE_CHILDREN;
        }

        return null;
    }
}
