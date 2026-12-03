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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pocketmine\math\Vector2;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\serializer\BitSet;
use pocketmine\network\mcpe\protocol\types\BlockPosition;
use pocketmine\network\mcpe\protocol\types\ChunkPosition;
use pocketmine\network\mcpe\protocol\types\DimensionIds;
use pocketmine\network\mcpe\protocol\types\EmoteType;
use pocketmine\network\mcpe\protocol\types\entity\Attribute;
use pocketmine\network\mcpe\protocol\types\entity\EntityLink;
use pocketmine\network\mcpe\protocol\types\entity\PropertySyncData;
use pocketmine\network\mcpe\protocol\types\InputMode;
use pocketmine\network\mcpe\protocol\types\InteractionMode;
use pocketmine\network\mcpe\protocol\types\inventory\FullContainerName;
use pocketmine\network\mcpe\protocol\types\inventory\HandSlot;
use pocketmine\network\mcpe\protocol\types\inventory\ItemStack;
use pocketmine\network\mcpe\protocol\types\inventory\ItemStackWrapper;
use pocketmine\network\mcpe\protocol\types\MovePlayerTeleportData;
use pocketmine\network\mcpe\protocol\types\PassengerOfBlockData;
use pocketmine\network\mcpe\protocol\types\PlayerAuthInputFlags;
use pocketmine\network\mcpe\protocol\types\PlayerAuthInputVehicleInfo;
use pocketmine\network\mcpe\protocol\types\PlayerBlockAction;
use pocketmine\network\mcpe\protocol\types\PlayMode;
use pocketmine\network\mcpe\protocol\types\SubChunkPacketEntry;
use pocketmine\network\mcpe\protocol\types\SubChunkPacketHeightMapInfo;
use pocketmine\network\mcpe\protocol\types\SubChunkPacketHeightMapType;
use pocketmine\network\mcpe\protocol\types\SubChunkPosition;
use pocketmine\network\mcpe\protocol\types\SubChunkPositionOffset;
use pocketmine\network\mcpe\protocol\types\SubChunkRequestResult;
use function array_fill;

final class HotPacketRoundTripTest extends TestCase{

	/**
	 * @return iterable<string, array{int}>
	 */
	public static function protocolProvider() : iterable{
		yield '1.20.0' => [ProtocolInfo::PROTOCOL_1_20_0];
		yield '1.21.50' => [ProtocolInfo::PROTOCOL_1_21_50];
		yield '1.26.20' => [ProtocolInfo::PROTOCOL_1_26_20];
		yield '1.26.40' => [ProtocolInfo::PROTOCOL_1_26_40];
		yield '1.26.45' => [ProtocolInfo::PROTOCOL_1_26_45];
		yield '1.26.50' => [ProtocolInfo::PROTOCOL_1_26_50];
		yield '1.26.60' => [ProtocolInfo::PROTOCOL_1_26_60];
	}

	/**
	 * @template TPacket of DataPacket
	 * @param TPacket $packet
	 * @return TPacket
	 */
	private static function roundTrip(DataPacket $packet, int $protocolId) : DataPacket{
		$writer = new ByteBufferWriter();
		$packet->encode($writer, $protocolId);
		$bytes1 = $writer->getData();

		$decoded = new ($packet::class)();
		$reader = new ByteBufferReader($bytes1);
		$decoded->decode($reader, $protocolId);
		self::assertSame(0, $reader->getUnreadLength(), $packet->getName() . " left trailing unread bytes on protocol $protocolId");

		$writer2 = new ByteBufferWriter();
		$decoded->encode($writer2, $protocolId);
		self::assertSame($bytes1, $writer2->getData(), $packet->getName() . " re-encode mismatch on protocol $protocolId");

		return $decoded;
	}

	public function testBitSetEdgeCases() : void{
		// Non-list parts array normalization
		$bs = new BitSet(65, [2 => 0b101, 5 => 1]);
		self::assertTrue($bs->get(0));
		self::assertFalse($bs->get(1));
		self::assertTrue($bs->get(2));
		self::assertTrue($bs->get(64));

		// Toggle bits across word boundary (63 -> 64)
		$bs->set(63, true);
		self::assertTrue($bs->get(63));
		$bs->set(63, false);
		self::assertFalse($bs->get(63));

		// Out of bounds
		$this->expectException(\InvalidArgumentException::class);
		$bs->get(65);
	}

	#[DataProvider('protocolProvider')]
	public function testPlayerAuthInputRoundTrip(int $protocolId) : void{
		$flags = new BitSet(PlayerAuthInputFlags::NUMBER_OF_FLAGS);
		$flags->set(PlayerAuthInputFlags::UP, true);
		$flags->set(PlayerAuthInputFlags::SPRINTING, true);
		if($protocolId >= ProtocolInfo::PROTOCOL_1_21_50){
			$flags->set(PlayerAuthInputFlags::SNEAK_CURRENT_RAW, true);
		}
		if($protocolId >= ProtocolInfo::PROTOCOL_1_26_40){
			$flags->set(PlayerAuthInputFlags::INTERNAL_UPDATE, true);
		}

		$plain = PlayerAuthInputPacket::create(
			new Vector3(1.5, 64.0, -3.25),
			12.5,
			90.0,
			90.0,
			0.0,
			1.0,
			clone $flags,
			InputMode::MOUSE_KEYBOARD,
			PlayMode::NORMAL,
			InteractionMode::CROSSHAIR,
			null,
			new Vector2(0.25, -0.5),
			1234,
			new Vector3(0.0, -0.0784, 0.0),
			null,
			null,
			null,
			null,
			0.0,
			1.0,
			new Vector3(0.0, 0.0, 1.0),
			new Vector2(0.0, 1.0)
		);
		$decodedPlain = self::roundTrip($plain, $protocolId);
		self::assertTrue($decodedPlain->getInputFlags()->get(PlayerAuthInputFlags::UP));
		self::assertTrue($decodedPlain->getInputFlags()->get(PlayerAuthInputFlags::SPRINTING));
		if($protocolId < ProtocolInfo::PROTOCOL_1_26_40){
			self::assertFalse($decodedPlain->getInputFlags()->get(PlayerAuthInputFlags::INTERNAL_UPDATE));
		}
		self::assertNull($decodedPlain->getBlockActions());
		self::assertNull($decodedPlain->getVehicleInfo());

		$populated = PlayerAuthInputPacket::create(
			new Vector3(10.0, 70.0, 20.0),
			-5.0,
			180.0,
			180.0,
			0.5,
			-0.5,
			clone $flags,
			InputMode::TOUCHSCREEN,
			PlayMode::NORMAL,
			InteractionMode::TOUCH,
			null,
			new Vector2(0.0, 0.0),
			1235,
			new Vector3(0.1, 0.0, -0.1),
			null,
			null,
			[PlayerBlockAction::stopBreak()],
			$protocolId >= ProtocolInfo::PROTOCOL_1_20_70 ? new PlayerAuthInputVehicleInfo(new Vector2(1.5, -2.5), 42) : null,
			0.5,
			-0.5,
			new Vector3(1.0, 0.0, 0.0),
			new Vector2(0.5, -0.5)
		);
		$decodedPop = self::roundTrip($populated, $protocolId);
		$blockActions = $decodedPop->getBlockActions();
		self::assertNotNull($blockActions);
		self::assertCount(1, $blockActions);
		if($protocolId >= ProtocolInfo::PROTOCOL_1_20_70){
			$vehicleInfo = $decodedPop->getVehicleInfo();
			self::assertNotNull($vehicleInfo);
			self::assertSame(42, $vehicleInfo->getPredictedVehicleActorUniqueId());
		}
	}

	#[DataProvider('protocolProvider')]
	public function testMoveActorDeltaRoundTrip(int $protocolId) : void{
		$empty = MoveActorDeltaPacket::create(10, null, null, null, null, null, null, true, false, false, false, 0);
		self::roundTrip($empty, $protocolId);

		$full = MoveActorDeltaPacket::create(
			11,
			12.5,
			64.0,
			-4.25,
			45.0,
			90.0,
			180.0,
			true,
			true,
			true,
			$protocolId >= ProtocolInfo::PROTOCOL_1_26_40,
			$protocolId >= ProtocolInfo::PROTOCOL_1_26_50 ? 3 : 0
		);
		$decoded = self::roundTrip($full, $protocolId);
		self::assertSame(12.5, $decoded->xPos);
		self::assertSame(64.0, $decoded->yPos);
		self::assertSame(-4.25, $decoded->zPos);
	}

	#[DataProvider('protocolProvider')]
	public function testSubChunkRoundTrip(int $protocolId) : void{
		$heights = new SubChunkPacketHeightMapInfo(array_fill(0, 256, 5));
		$entries = [
			new SubChunkPacketEntry(
				new SubChunkPositionOffset(0, 1, -1),
				SubChunkRequestResult::SUCCESS,
				"terrain-bytes",
				SubChunkPacketHeightMapType::DATA,
				$heights,
				$protocolId >= ProtocolInfo::PROTOCOL_1_21_90 ? SubChunkPacketHeightMapType::DATA : SubChunkPacketHeightMapType::ALL_COPIED,
				$protocolId >= ProtocolInfo::PROTOCOL_1_21_90 ? $heights : null,
				null
			),
			new SubChunkPacketEntry(
				new SubChunkPositionOffset(1, 0, 0),
				SubChunkRequestResult::SUCCESS_ALL_AIR,
				$protocolId >= ProtocolInfo::PROTOCOL_1_26_40 ? null : "",
				SubChunkPacketHeightMapType::NO_DATA,
				null,
				SubChunkPacketHeightMapType::ALL_COPIED,
				null,
				null
			),
		];
		$pk = SubChunkPacket::create(false, DimensionIds::OVERWORLD, new SubChunkPosition(3, 4, -5), $entries);
		$decoded = self::roundTrip($pk, $protocolId);
		self::assertCount(2, $decoded->getEntries());
		self::assertSame("terrain-bytes", $decoded->getEntries()[0]->getTerrainData());
	}

	#[DataProvider('protocolProvider')]
	public function testMovePlayerRoundTrip(int $protocolId) : void{
		$normal = MovePlayerPacket::simple(5, new Vector3(1.0, 2.0, 3.0), 10.0, 20.0, 30.0, MovePlayerPacket::MODE_NORMAL, true, 0, 100);
		$decodedNormal = self::roundTrip($normal, $protocolId);
		self::assertNull($decodedNormal->telemetryData);

		$tp = MovePlayerPacket::create(5, new Vector3(1.0, 2.0, 3.0), 10.0, 20.0, 30.0, MovePlayerPacket::MODE_TELEPORT, false, 0, new MovePlayerTeleportData(1, 2), 101);
		$decodedTp = self::roundTrip($tp, $protocolId);
		self::assertNotNull($decodedTp->telemetryData);
		self::assertSame(1, $decodedTp->telemetryData->getCause());
		self::assertSame(2, $decodedTp->telemetryData->getSourceActorType());
	}

	#[DataProvider('protocolProvider')]
	public function testAddActorRoundTrip(int $protocolId) : void{
		$pk = AddActorPacket::create(
			100,
			101,
			"minecraft:zombie",
			new Vector3(1.0, 64.0, 2.0),
			new Vector3(0.0, 0.0, 0.0),
			0.0,
			45.0,
			45.0,
			45.0,
			[new Attribute("minecraft:health", 0.0, 20.0, 20.0)],
			[],
			new PropertySyncData([], []),
			[new EntityLink(100, 200, EntityLink::TYPE_RIDER, true, false, 0.0)],
			$protocolId >= ProtocolInfo::PROTOCOL_1_26_60 ? new PassengerOfBlockData(new BlockPosition(1, 64, 2), new Vector3(0.0, 0.5, 0.0), 90.0, 180.0, EmoteType::STANDING) : null
		);
		$decoded = self::roundTrip($pk, $protocolId);
		self::assertCount(1, $decoded->attributes);
		self::assertCount(1, $decoded->links);
		if($protocolId >= ProtocolInfo::PROTOCOL_1_26_60){
			self::assertNotNull($decoded->passengerBlockData);
		}
	}

	#[DataProvider('protocolProvider')]
	public function testInventorySlotRoundTrip(int $protocolId) : void{
		$nullItem = ItemStackWrapper::legacy(ItemStack::null());
		$container = new FullContainerName(1, $protocolId >= ProtocolInfo::PROTOCOL_1_21_20 ? 7 : null);
		$pk = InventorySlotPacket::create(0, 3, $container, 0, $nullItem, $nullItem);
		if($protocolId >= ProtocolInfo::PROTOCOL_1_21_20){
			self::roundTrip($pk, $protocolId);
		}else{
			$writer = new ByteBufferWriter();
			$pk->encode($writer, $protocolId);
			$decoded = new InventorySlotPacket();
			$reader = new ByteBufferReader($writer->getData());
			$decoded->decode($reader, $protocolId);
			self::assertSame(0, $reader->getUnreadLength());
			self::assertSame(3, $decoded->inventorySlot);
		}

		if($protocolId >= ProtocolInfo::PROTOCOL_1_26_20){
			$pkNullOpt = InventorySlotPacket::create(0, 4, null, 0, null, $nullItem);
			$decoded = self::roundTrip($pkNullOpt, $protocolId);
			self::assertNull($decoded->containerName);
			self::assertNull($decoded->storage);
		}
	}

	#[DataProvider('protocolProvider')]
	public function testAnimateRoundTrip(int $protocolId) : void{
		$pk = AnimatePacket::create(7, AnimatePacket::ACTION_SWING_ARM, 0.0, null, HandSlot::MAINHAND);
		self::roundTrip($pk, $protocolId);

		if($protocolId >= ProtocolInfo::PROTOCOL_1_21_130){
			$pkWithSource = AnimatePacket::create(7, AnimatePacket::ACTION_SWING_ARM, 0.0, "attack", HandSlot::OFFHAND);
			$decoded = self::roundTrip($pkWithSource, $protocolId);
			self::assertSame("attack", $decoded->swingSource);
		}
	}

	#[DataProvider('protocolProvider')]
	public function testLevelChunkRoundTrip(int $protocolId) : void{
		$pkNoLimit = LevelChunkPacket::create(new ChunkPosition(2, -3), DimensionIds::OVERWORLD, 4, null, false, [], "chunk", false);
		self::roundTrip($pkNoLimit, $protocolId);

		$pkFull = LevelChunkPacket::create(new ChunkPosition(2, -3), DimensionIds::OVERWORLD, 0, LevelChunkPacket::SUB_CHUNK_REQUEST_LIMIT_NONE, false, [], "chunk", $protocolId >= ProtocolInfo::PROTOCOL_1_26_60);
		self::roundTrip($pkFull, $protocolId);

		$pkTrunc = LevelChunkPacket::create(new ChunkPosition(2, -3), DimensionIds::OVERWORLD, 0, 8, true, [123456789], "chunk", false);
		self::roundTrip($pkTrunc, $protocolId);
	}
}
