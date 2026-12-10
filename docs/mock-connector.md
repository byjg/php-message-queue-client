---
sidebar_position: 6
---

# Mock Connector

The Mock Connector is a connector that simulates a message queue for testing purposes without requiring an actual message queue server setup.

:::tip Testing
The Mock Connector stores messages in memory using a static array and provides a simplified way to test message queue functionality without external dependencies.
:::

## Usage

### Instantiate the Connector

```php
<?php
use ByJG\MessageQueueClient\Connector\ConnectorFactory;
use ByJG\MessageQueueClient\MockConnector;
use ByJG\Util\Uri;

// Register the connector and associate with a scheme
ConnectorFactory::registerConnector(MockConnector::class);

// Create a connector
$connector = ConnectorFactory::create(new Uri("mock://local"));
```

### Publish & Consume

:::note
The usage is the same as other connectors. See the main documentation for basic publish and consume examples.
:::

### How it Works Internally

The MockConnector:
- Stores messages in a static array (`$mockedConnections`) keyed by a hash of the connection URI
- When publishing, adds the envelope to this array under the appropriate pipe name
- When consuming, passes each message of the pipe to the callback function, in order, and returns when the pipe is
  empty (a real connector would wait for the next message). An empty pipe returns without calling the callback
- The value the callback returns is honoured: `Message::REQUEUE` puts the message back at the end of the pipe, and
  `Message::EXIT` stops consuming after that message (the others stay in the pipe). `Message::ACK` and
  `Message::NACK` just remove the message
- If an exception occurs during callback processing, it calls the error callback and re-throws the exception

### Protocol Information

| Protocol | URI Example  | Notes                                                     |
|----------|--------------|-----------------------------------------------------------|
| mock     | mock://local | This emulates a pub/sub consumer. It is for use on tests. |

----
[Open source ByJG](http://opensource.byjg.com)
