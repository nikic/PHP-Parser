<?php
declare(strict_types=1);

namespace PhpParser\Node\Scalar;

use PhpParser\Node\Stmt\Echo_;
use PhpParser\ParserFactory;

class DNumberTest extends \PHPUnit\Framework\TestCase {
    public function testFromStringZero(): void {
        $number = Float_::fromString('0');

        $this->assertSame(0.0, $number->value);
        $this->assertSame('0', $number->getAttribute('rawValue'));
    }

    public function testRawValue(): void {
        $parser = (new ParserFactory())->createForNewestSupportedVersion();
        $nodes = $parser->parse('<?php echo 1_234.56;');

        $echo = $nodes[0];
        $this->assertInstanceOf(Echo_::class, $echo);

        /** @var Echo_ $echo */
        $dnumber = $echo->exprs[0];
        $this->assertInstanceOf(Float_::class, $dnumber);

        /** @var Float_ $dnumber */
        $this->assertSame(1234.56, $dnumber->value);
        $this->assertSame('1_234.56', $dnumber->getAttribute('rawValue'));
    }
}
