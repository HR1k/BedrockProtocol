<?php

/*
 * This file is part of BedrockProtocol.
 * Copyright (C) 2014-2022 PocketMine Team <https://github.com/pmmp/BedrockProtocol>
 *
 * BedrockProtocol is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

declare(strict_types=1);

namespace pocketmine\network\mcpe\protocol;

use PHPUnit\Framework\TestCase;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pocketmine\network\mcpe\protocol\serializer\PacketBatch;

class DataPacketTest extends TestCase{

	public function testHeaderFidelity() : void{
		$pk = new TestPacket();
		$pk->senderSubId = 3;
		$pk->recipientSubId = 2;

		$serializer = new ByteBufferWriter();
		$pk->encode($serializer, ProtocolInfo::CURRENT_PROTOCOL);

		$pk2 = new TestPacket();
		$pk2->decode(new ByteBufferReader($serializer->getData()), ProtocolInfo::CURRENT_PROTOCOL);
		self::assertSame($pk2->senderSubId, 3);
		self::assertSame($pk2->recipientSubId, 2);
	}

	public function testGetName() : void{
		$pk = new TestPacket();
		self::assertSame('TestPacket', $pk->getName());

		$anon = new class extends DataPacket{
			protected function decodePayload(ByteBufferReader $in, int $protocolId) : void{}
			protected function encodePayload(ByteBufferWriter $out, int $protocolId) : void{}
			public function handle(PacketHandlerInterface $handler) : bool{ return false; }
		};
		self::assertSame((new \ReflectionClass($anon))->getShortName(), $anon->getName());
	}

	public function testPacketBatchEncodeReuse() : void{
		$packets = [
			AnimatePacket::create(1, AnimatePacket::ACTION_SWING_ARM),
			AnimatePacket::create(2, AnimatePacket::ACTION_CRITICAL_HIT, 1.5, 'attack'),
			AnimatePacket::create(3, AnimatePacket::ACTION_SWING_ARM),
		];
		$out = new ByteBufferWriter();
		PacketBatch::encodePackets($out, ProtocolInfo::CURRENT_PROTOCOL, $packets);

		$decoded = [];
		foreach(PacketBatch::decodePackets(new ByteBufferReader($out->getData()), ProtocolInfo::CURRENT_PROTOCOL, PacketPool::getInstance()) as $pk){
			$decoded[] = $pk;
		}
		self::assertCount(3, $decoded);
		self::assertInstanceOf(AnimatePacket::class, $decoded[0]);
		self::assertInstanceOf(AnimatePacket::class, $decoded[1]);
		self::assertInstanceOf(AnimatePacket::class, $decoded[2]);
		self::assertSame(1, $decoded[0]->actorRuntimeId);
		self::assertSame(2, $decoded[1]->actorRuntimeId);
		self::assertSame('attack', $decoded[1]->swingSource);
		self::assertSame(3, $decoded[2]->actorRuntimeId);
	}
}
