<?php

namespace Tests\Support;

use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;

/** app/ এর কোডে লেখা সব বাংলা লেখা; জোড়া দেওয়া লেখা "{0} টাকা পাওয়া গেছে" ছাঁচে (lang/en/text.php এর মতো) */
final class BengaliLiterals extends NodeVisitorAbstract
{
    /** @var array<string, string> লেখা => ফাইল:লাইন */
    private array $found = [];

    private array $seen = [];

    private string $file = '';

    public static function in(string $directory): array
    {
        $self = new self;
        $parser = (new ParserFactory)->createForNewestSupportedVersion();
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            // ডেমোর তথ্য ও কমান্ড লাইনের লেখা ব্রাউজারে যায় না
            if ($file->getExtension() !== 'php' || preg_match('#/(Demo|Console)/|/(BanglaScript|Translator)\.php$#', $path)) {
                continue;
            }
            [$self->file, $self->seen] = [basename($path), []];
            $tree = $parser->parse(file_get_contents($path));
            (new NodeTraverser($self))->traverse($tree);
        }

        return $self->found;
    }

    public function enterNode(Node $node)
    {
        if ($node instanceof Node\Attribute) {
            return NodeVisitor::DONT_TRAVERSE_CHILDREN;
        }
        if (isset($this->seen[spl_object_id($node)])
            || ! ($node instanceof Node\Scalar\String_ || $node instanceof Node\Scalar\InterpolatedString || $node instanceof Node\Expr\BinaryOp\Concat)) {
            return null;
        }
        $parts = [];
        $this->flatten($node, $parts);
        $i = 0;
        $text = implode('', array_map(function ($part) use (&$i) {
            return is_string($part) ? $part : '{'.$i++.'}';
        }, $parts));
        if (preg_match('/[\x{0980}-\x{09F2}\x{09F4}-\x{09FE}]/u', $text)) {
            $this->found[$text] ??= $this->file.':'.$node->getStartLine();
        }

        return null;
    }

    private function flatten(Node $node, array &$parts): void
    {
        $this->seen[spl_object_id($node)] = true;
        if ($node instanceof Node\Expr\BinaryOp\Concat) {
            $this->flatten($node->left, $parts);
            $this->flatten($node->right, $parts);
        } elseif ($node instanceof Node\Scalar\String_) {
            $parts[] = $node->value;
        } elseif ($node instanceof Node\Scalar\InterpolatedString) {
            foreach ($node->parts as $part) {
                $parts[] = $part instanceof Node\InterpolatedStringPart ? $part->value : $part;
            }
        } else {
            $parts[] = $node;
        }
    }
}
