<?php

namespace Tests;

use ByJG\MessageQueueClient\Connector\ConnectorFactory;
use ByJG\MessageQueueClient\Connector\Pipe;
use ByJG\MessageQueueClient\Envelope;
use ByJG\MessageQueueClient\Exception\InvalidClassException;
use ByJG\MessageQueueClient\Exception\ProtocolNotRegisteredException;
use ByJG\MessageQueueClient\Message;
use ByJG\MessageQueueClient\MockConnector;
use ByJG\Util\Uri;
use PHPUnit\Framework\TestCase;

class MockConnectorTest extends TestCase
{
    /**
     * @throws InvalidClassException
     * @throws ProtocolNotRegisteredException
     */
    public function testPublishConsume()
    {
        ConnectorFactory::registerConnector(MockConnector::class);
        $connector = ConnectorFactory::create(new Uri("mock://local"));

        $this->assertInstanceOf(MockConnector::class, $connector);

        $pipe = new Pipe("test");
        $message = new Message("body");
        $connector->publish(new Envelope($pipe, $message));

        $connector->consume($pipe, function (Envelope $envelope) {
            $this->assertEquals("body", $envelope->getMessage()->getBody());
            return Message::ACK;
        }, function () {
            $this->fail();
        });
    }

    private function connectorWith(Pipe $pipe, array $bodies): MockConnector
    {
        MockConnector::$mockedConnections = [];
        $connector = new MockConnector();
        $connector->setUp(new Uri("mock://local"));
        foreach ($bodies as $body) {
            $connector->publish(new Envelope($pipe, new Message($body)));
        }
        return $connector;
    }

    /**
     * consume() processes every message in the pipe, then returns: the callback is never called without a message
     */
    public function testConsumeProcessesEveryMessageAndReturns(): void
    {
        $pipe = new Pipe("test");
        $connector = $this->connectorWith($pipe, ["first", "second"]);

        $received = [];
        $connector->consume($pipe, function (?Envelope $envelope) use (&$received) {
            $received[] = $envelope?->getMessage()->getBody();
            return Message::ACK;
        }, function () {
            $this->fail();
        });

        $this->assertEquals(["first", "second"], $received);
    }

    public function testConsumeAnEmptyPipeDoesNotCallTheCallback(): void
    {
        $pipe = new Pipe("test");
        $connector = $this->connectorWith($pipe, []);

        $calls = 0;
        $connector->consume($pipe, function () use (&$calls) {
            $calls++;
            return Message::ACK;
        }, function () {
            $this->fail();
        });

        $this->assertEquals(0, $calls);
    }

    /**
     * Message::EXIT stops consume() after that message; the others stay in the pipe
     */
    public function testConsumeStopsOnExit(): void
    {
        $pipe = new Pipe("test");
        $connector = $this->connectorWith($pipe, ["first", "second"]);

        $received = [];
        $onReceive = function (Envelope $envelope) use (&$received) {
            $received[] = $envelope->getMessage()->getBody();
            return Message::ACK | Message::EXIT;
        };
        $connector->consume($pipe, $onReceive, fn() => $this->fail());
        $this->assertEquals(["first"], $received);

        $connector->consume($pipe, $onReceive, fn() => $this->fail());
        $this->assertEquals(["first", "second"], $received);
    }

    /**
     * Message::REQUEUE puts the message back at the end of the pipe, so it is received again
     */
    public function testConsumeRequeue(): void
    {
        $pipe = new Pipe("test");
        $connector = $this->connectorWith($pipe, ["first", "second"]);

        $received = [];
        $connector->consume($pipe, function (Envelope $envelope) use (&$received) {
            $body = $envelope->getMessage()->getBody();
            $result = in_array($body, $received) ? Message::ACK : Message::REQUEUE;
            $received[] = $body;
            return $result;
        }, fn() => $this->fail());

        $this->assertEquals(["first", "second", "first", "second"], $received);
    }
}
