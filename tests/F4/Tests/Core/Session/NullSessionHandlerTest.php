<?php

declare(strict_types=1);

namespace F4\Tests\Core\Session;

use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

use F4\Core\NullSessionHandler;

final class NullSessionHandlerTest extends TestCase
{
    #[RunInSeparateProcess]
    public function testDoesNothing(): void
    {
        $handler = new NullSessionHandler();
        $this->assertTrue($handler->start());
        $this->assertSame(PHP_SESSION_NONE, session_status(), 'no PHP session is started');
        $this->assertSame([], $_SESSION);
        $this->assertSame('value', $handler->set('key', 'value'));
        $this->assertNull($handler->get('key'), 'nothing is stored');
        $this->assertSame([], $handler->get());
        $this->assertTrue($handler->commit());
        $this->assertTrue($handler->regenerate());
        $this->assertTrue($handler->reset());
        $this->assertTrue($handler->setName('X'));
        $this->assertSame('', $handler->getName());
        $this->assertTrue($handler->setParameters(['path' => '/x']));
        $this->assertSame([], $handler->getParameters());
        $this->assertTrue($handler->open('', ''));
        $this->assertSame('', $handler->read('id'));
        $this->assertTrue($handler->write('id', 'data'));
        $this->assertSame('', $handler->read('id'), 'nothing is persisted');
        $this->assertTrue($handler->destroy('id'));
        $this->assertSame(0, $handler->gc(0));
        $this->assertTrue($handler->close());
    }
}
