<?php declare(strict_types=1);

namespace PhpParser;

use PhpParser\NodeVisitor\CommentAnnotatingVisitor;

class CommentPositionTest extends \PHPUnit\Framework\TestCase {
    public function testParserReuse(): void {
        $parser = (new ParserFactory())->createForNewestSupportedVersion();
        $stmts = $parser->parse('<?php /** doc */ /* before */ function f() { return /* value */ 42; } // end');
        $this->assertInstanceOf(Node\Stmt\Function_::class, $stmts[0]);
        $this->assertInstanceOf(Comment\Doc::class, $stmts[0]->getComments()[0]);
        $this->assertSame('/* before */', $stmts[0]->getComments()[1]->getText());
        $this->assertSame('/* value */', $stmts[0]->stmts[0]->expr->getComments()[0]->getText());
        $this->assertInstanceOf(Node\Stmt\Nop::class, $stmts[1]);
        $this->assertSame('// end', $stmts[1]->getComments()[0]->getText());

        $stmts = $parser->parse('<?php echo "/* string */";');
        $this->assertSame([], $stmts[0]->getComments());

        $stmts = $parser->parse('<?php /* next */ echo 1;');
        $this->assertSame('/* next */', $stmts[0]->getComments()[0]->getText());
    }

    public function testVisitorWithoutPositions(): void {
        $parser = (new ParserFactory())->createForNewestSupportedVersion();
        $stmts = $parser->parse('<?php /** doc */ echo 1;');
        $comments = $stmts[0]->getComments();
        $this->assertCount(1, $comments);
        $stmts[0]->setAttribute('comments', []);

        $traverser = new NodeTraverser(new CommentAnnotatingVisitor($parser->getTokens()));
        $traverser->traverse($stmts);
        $this->assertEquals($comments, $stmts[0]->getComments());
    }
}
