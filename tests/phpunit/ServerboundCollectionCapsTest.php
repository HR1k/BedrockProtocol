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
use pmmp\encoding\Byte;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\LE;
use pmmp\encoding\VarInt;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;
use pocketmine\network\mcpe\protocol\types\entity\ByteMetadataProperty;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataProperties;
use pocketmine\network\mcpe\protocol\types\entity\PropertySyncData;
use pocketmine\network\mcpe\protocol\types\entity\StringMetadataProperty;
use pocketmine\network\mcpe\protocol\types\EntityDiagnosticTimingInfo;
use pocketmine\network\mcpe\protocol\types\inventory\InventoryTransactionChangedSlotsHack;
use pocketmine\network\mcpe\protocol\types\inventory\NormalTransactionData;
use pocketmine\network\mcpe\protocol\types\inventory\stackrequest\ItemStackRequest;
use pocketmine\network\mcpe\protocol\types\ItemInteractionData;
use pocketmine\network\mcpe\protocol\types\MemoryCategoryCounter;
use pocketmine\network\mcpe\protocol\types\ResourcePackClientResponseStatus;
use pocketmine\network\mcpe\protocol\types\SystemCategory;
use pocketmine\network\mcpe\protocol\types\SystemDiagnosticTimingInfo;
use pocketmine\network\mcpe\protocol\types\WhiskerScopeDataSummary;
use function array_fill;

class ServerboundCollectionCapsTest extends TestCase{

	public function testResourcePackClientResponseRoundTripAndBoundary() : void{
		foreach([ProtocolInfo::PROTOCOL_1_26_60, ProtocolInfo::PROTOCOL_1_26_40, ProtocolInfo::PROTOCOL_1_26_30, ProtocolInfo::PROTOCOL_1_20_0] as $protocolId){
			$packIds = ["pack-a", "pack-b", "pack-c"];
			$packet = ResourcePackClientResponsePacket::create(ResourcePackClientResponseStatus::SEND_PACKS, $packIds);

			$out = new ByteBufferWriter();
			$packet->encode($out, $protocolId);

			$decoded = new ResourcePackClientResponsePacket();
			$decoded->decode(new ByteBufferReader($out->getData()), $protocolId);

			self::assertSame(ResourcePackClientResponseStatus::SEND_PACKS, $decoded->status);
			self::assertSame($packIds, $decoded->packIds);

			$maxPackIds = array_fill(0, 1024, "p");
			$boundaryPacket = ResourcePackClientResponsePacket::create(ResourcePackClientResponseStatus::SEND_PACKS, $maxPackIds);
			$boundaryOut = new ByteBufferWriter();
			$boundaryPacket->encode($boundaryOut, $protocolId);

			$boundaryDecoded = new ResourcePackClientResponsePacket();
			$boundaryDecoded->decode(new ByteBufferReader($boundaryOut->getData()), $protocolId);
			self::assertCount(1024, $boundaryDecoded->packIds);
		}
	}

	public function testResourcePackClientResponseRejectsOversizedModernCount() : void{
		foreach([ProtocolInfo::PROTOCOL_1_26_60, ProtocolInfo::PROTOCOL_1_26_40] as $protocolId){
			$out = new ByteBufferWriter();
			VarInt::writeUnsignedInt($out, ProtocolInfo::RESOURCE_PACK_CLIENT_RESPONSE_PACKET);
			VarInt::writeUnsignedInt($out, ResourcePackClientResponseStatus::SEND_PACKS->toOrdinal());
			CommonTypes::putString($out, ResourcePackClientResponseStatus::SEND_PACKS->value);
			VarInt::writeUnsignedInt($out, 1025);

			$decoded = new ResourcePackClientResponsePacket();
			try{
				$decoded->decode(new ByteBufferReader($out->getData()), $protocolId);
				self::fail("Expected PacketDecodeException for oversized packIds on protocol $protocolId");
			}catch(PacketDecodeException $e){
				self::assertStringContainsString("List count exceeds allowed maximum", $e->getMessage());
			}
		}
	}

	public function testResourcePackClientResponseRejectsOversizedLegacyCount() : void{
		foreach([ProtocolInfo::PROTOCOL_1_26_30, ProtocolInfo::PROTOCOL_1_20_0] as $protocolId){
			$out = new ByteBufferWriter();
			VarInt::writeUnsignedInt($out, ProtocolInfo::RESOURCE_PACK_CLIENT_RESPONSE_PACKET);
			Byte::writeUnsigned($out, ResourcePackClientResponseStatus::SEND_PACKS->toOrdinal() + 1);
			LE::writeUnsignedShort($out, 1025);

			$decoded = new ResourcePackClientResponsePacket();
			try{
				$decoded->decode(new ByteBufferReader($out->getData()), $protocolId);
				self::fail("Expected PacketDecodeException for oversized legacy packIds on protocol $protocolId");
			}catch(PacketDecodeException $e){
				self::assertStringContainsString("List count exceeds allowed maximum", $e->getMessage());
			}
		}
	}

	public function testServerboundDiagnosticsRoundTrip() : void{
		foreach([ProtocolInfo::PROTOCOL_1_26_60, ProtocolInfo::PROTOCOL_1_26_50, ProtocolInfo::PROTOCOL_1_26_20] as $protocolId){
			$packet = ServerboundDiagnosticsPacket::create(
				60.0,
				1.0,
				2.0,
				3.0,
				4.0,
				5.0,
				6.0,
				7.0,
				8.0,
				[new MemoryCategoryCounter(0, 128)],
				[new EntityDiagnosticTimingInfo("Zombie", "minecraft:zombie", 1000, 10, new Vector3(1.0, 2.0, 3.0), "overworld")],
				[new SystemDiagnosticTimingInfo("Tick", 1, 2000, 20)],
				$protocolId >= ProtocolInfo::PROTOCOL_1_26_40 ? [new SystemCategory("Gameplay", 1)] : null,
				$protocolId >= ProtocolInfo::PROTOCOL_1_26_30 ? [new WhiskerScopeDataSummary("root", "", 1, 2, 3)] : []
			);

			$out = new ByteBufferWriter();
			$packet->encode($out, $protocolId);

			$decoded = new ServerboundDiagnosticsPacket();
			$decoded->decode(new ByteBufferReader($out->getData()), $protocolId);

			self::assertCount(1, $decoded->getEntityDiagnostics());
			self::assertCount(1, $decoded->getSystemDiagnostics());
			if($protocolId >= ProtocolInfo::PROTOCOL_1_26_40){
				$categories = $decoded->getSystemCategories();
				self::assertNotNull($categories);
				self::assertCount(1, $categories);
			}
		}
	}

	public function testServerboundDiagnosticsRejectsOversizedLists() : void{
		$writeHeader = static function(ByteBufferWriter $out) : void{
			VarInt::writeUnsignedInt($out, ProtocolInfo::SERVERBOUND_DIAGNOSTICS_PACKET);
			for($i = 0; $i < 9; ++$i){
				LE::writeFloat($out, 0.0);
			}
			VarInt::writeUnsignedInt($out, 0); //memoryCategoryValues
		};

		//1. Oversized entityDiagnostics
		$out = new ByteBufferWriter();
		$writeHeader($out);
		VarInt::writeUnsignedInt($out, 1025);
		try{
			(new ServerboundDiagnosticsPacket())->decode(new ByteBufferReader($out->getData()), ProtocolInfo::PROTOCOL_1_26_60);
			self::fail("Expected PacketDecodeException for oversized entityDiagnostics");
		}catch(PacketDecodeException $e){
			self::assertStringContainsString("List count exceeds allowed maximum", $e->getMessage());
		}

		//2. Oversized systemDiagnostics
		$out = new ByteBufferWriter();
		$writeHeader($out);
		VarInt::writeUnsignedInt($out, 0); //entityDiagnostics
		VarInt::writeUnsignedInt($out, 1025); //systemDiagnostics
		try{
			(new ServerboundDiagnosticsPacket())->decode(new ByteBufferReader($out->getData()), ProtocolInfo::PROTOCOL_1_26_60);
			self::fail("Expected PacketDecodeException for oversized systemDiagnostics");
		}catch(PacketDecodeException $e){
			self::assertStringContainsString("List count exceeds allowed maximum", $e->getMessage());
		}

		//3a. Oversized systemCategories on >= 1.26.60 (optional present)
		$out = new ByteBufferWriter();
		$writeHeader($out);
		VarInt::writeUnsignedInt($out, 0); //entityDiagnostics
		VarInt::writeUnsignedInt($out, 0); //systemDiagnostics
		CommonTypes::putBool($out, true); //systemCategories present
		VarInt::writeUnsignedInt($out, 1025); //systemCategories
		try{
			(new ServerboundDiagnosticsPacket())->decode(new ByteBufferReader($out->getData()), ProtocolInfo::PROTOCOL_1_26_60);
			self::fail("Expected PacketDecodeException for oversized optional systemCategories");
		}catch(PacketDecodeException $e){
			self::assertStringContainsString("List count exceeds allowed maximum", $e->getMessage());
		}

		//3b. Oversized systemCategories on 1.26.40 - 1.26.50 (non-optional)
		$out = new ByteBufferWriter();
		$writeHeader($out);
		VarInt::writeUnsignedInt($out, 0); //entityDiagnostics
		VarInt::writeUnsignedInt($out, 0); //systemDiagnostics
		VarInt::writeUnsignedInt($out, 1025); //systemCategories
		try{
			(new ServerboundDiagnosticsPacket())->decode(new ByteBufferReader($out->getData()), ProtocolInfo::PROTOCOL_1_26_50);
			self::fail("Expected PacketDecodeException for oversized required systemCategories");
		}catch(PacketDecodeException $e){
			self::assertStringContainsString("List count exceeds allowed maximum", $e->getMessage());
		}
	}

	public function testInventoryTransactionChangedSlotsRoundTripAndCaps() : void{
		foreach([ProtocolInfo::PROTOCOL_1_26_60, ProtocolInfo::PROTOCOL_1_26_20] as $protocolId){
			$changedSlots = [new InventoryTransactionChangedSlotsHack(0, [1, 2, 3])];
			$packet = InventoryTransactionPacket::create(1, $changedSlots, NormalTransactionData::new([]));

			$out = new ByteBufferWriter();
			$packet->encode($out, $protocolId);

			$decoded = new InventoryTransactionPacket();
			$decoded->decode(new ByteBufferReader($out->getData()), $protocolId);

			self::assertNotNull($decoded->requestChangedSlots);
			self::assertCount(1, $decoded->requestChangedSlots);
			self::assertSame([1, 2, 3], $decoded->requestChangedSlots[0]->getChangedSlotIndexes());
		}

		//Oversized requestChangedSlots on >= 1.26.30
		$out = new ByteBufferWriter();
		VarInt::writeUnsignedInt($out, ProtocolInfo::INVENTORY_TRANSACTION_PACKET);
		CommonTypes::writeLegacyItemStackRequestId($out, 1);
		CommonTypes::putBool($out, true);
		VarInt::writeUnsignedInt($out, 1025);
		try{
			(new InventoryTransactionPacket())->decode(new ByteBufferReader($out->getData()), ProtocolInfo::PROTOCOL_1_26_60);
			self::fail("Expected PacketDecodeException for oversized requestChangedSlots on >= 1.26.30");
		}catch(PacketDecodeException $e){
			self::assertStringContainsString("List count exceeds allowed maximum", $e->getMessage());
		}

		//Oversized requestChangedSlots on < 1.26.30
		$out = new ByteBufferWriter();
		VarInt::writeUnsignedInt($out, ProtocolInfo::INVENTORY_TRANSACTION_PACKET);
		CommonTypes::writeLegacyItemStackRequestId($out, 1);
		VarInt::writeUnsignedInt($out, 1025);
		try{
			(new InventoryTransactionPacket())->decode(new ByteBufferReader($out->getData()), ProtocolInfo::PROTOCOL_1_26_20);
			self::fail("Expected PacketDecodeException for oversized requestChangedSlots on < 1.26.30");
		}catch(PacketDecodeException $e){
			self::assertStringContainsString("List count exceeds allowed maximum", $e->getMessage());
		}

		//Oversized inner changedSlotIndexes in InventoryTransactionChangedSlotsHack
		$out = new ByteBufferWriter();
		Byte::writeUnsigned($out, 0);
		VarInt::writeUnsignedInt($out, 1025);
		try{
			InventoryTransactionChangedSlotsHack::read(new ByteBufferReader($out->getData()));
			self::fail("Expected PacketDecodeException for oversized changedSlotIndexes");
		}catch(PacketDecodeException $e){
			self::assertStringContainsString("List count exceeds allowed maximum", $e->getMessage());
		}

		//Oversized requestChangedSlots in ItemInteractionData (>= 1.26.40 and < 1.26.40)
		$out = new ByteBufferWriter();
		VarInt::writeSignedInt($out, 1);
		CommonTypes::putBool($out, true);
		VarInt::writeUnsignedInt($out, 1025);
		try{
			ItemInteractionData::read(new ByteBufferReader($out->getData()), ProtocolInfo::PROTOCOL_1_26_60);
			self::fail("Expected PacketDecodeException for oversized ItemInteractionData requestChangedSlots on >= 1.26.40");
		}catch(PacketDecodeException $e){
			self::assertStringContainsString("List count exceeds allowed maximum", $e->getMessage());
		}

		$out = new ByteBufferWriter();
		VarInt::writeSignedInt($out, 1);
		VarInt::writeUnsignedInt($out, 1025);
		try{
			ItemInteractionData::read(new ByteBufferReader($out->getData()), ProtocolInfo::PROTOCOL_1_26_30);
			self::fail("Expected PacketDecodeException for oversized ItemInteractionData requestChangedSlots on < 1.26.40");
		}catch(PacketDecodeException $e){
			self::assertStringContainsString("List count exceeds allowed maximum", $e->getMessage());
		}
	}

	public function testItemStackRequestFilterStringsRoundTripAndCap() : void{
		foreach([ProtocolInfo::PROTOCOL_1_26_60, ProtocolInfo::PROTOCOL_1_26_30] as $protocolId){
			$request = new ItemStackRequest(7, [], ["sword", "shield"], 0);
			$packet = ItemStackRequestPacket::create([$request]);

			$out = new ByteBufferWriter();
			$packet->encode($out, $protocolId);

			$decoded = new ItemStackRequestPacket();
			$decoded->decode(new ByteBufferReader($out->getData()), $protocolId);

			self::assertCount(1, $decoded->getRequests());
			self::assertSame(["sword", "shield"], $decoded->getRequests()[0]->getFilterStrings());

			$oversized = new ByteBufferWriter();
			CommonTypes::writeItemStackRequestId($oversized, 7);
			VarInt::writeUnsignedInt($oversized, 0); //actions
			VarInt::writeUnsignedInt($oversized, 1025); //filterStrings
			try{
				ItemStackRequest::read(new ByteBufferReader($oversized->getData()), $protocolId);
				self::fail("Expected PacketDecodeException for oversized filterStrings on protocol $protocolId");
			}catch(PacketDecodeException $e){
				self::assertStringContainsString("List count exceeds allowed maximum", $e->getMessage());
			}
		}
	}

	public function testEntityMetadataRoundTripBoundaryAndCap() : void{
		foreach([ProtocolInfo::PROTOCOL_1_26_60, ProtocolInfo::PROTOCOL_1_26_30] as $protocolId){
			$metadata = [
				EntityMetadataProperties::COLOR => new ByteMetadataProperty(5),
				EntityMetadataProperties::NAMETAG => new StringMetadataProperty("Alex"),
			];
			$packet = SetActorDataPacket::create(42, $metadata, new PropertySyncData([], []), 100);

			$out = new ByteBufferWriter();
			$packet->encode($out, $protocolId);

			$decoded = new SetActorDataPacket();
			$decoded->decode(new ByteBufferReader($out->getData()), $protocolId);

			self::assertSame(42, $decoded->actorRuntimeId);
			self::assertCount(2, $decoded->metadata);
			self::assertInstanceOf(ByteMetadataProperty::class, $decoded->metadata[EntityMetadataProperties::COLOR]);
			self::assertSame(5, $decoded->metadata[EntityMetadataProperties::COLOR]->getValue());
			self::assertInstanceOf(StringMetadataProperty::class, $decoded->metadata[EntityMetadataProperties::NAMETAG]);
			self::assertSame("Alex", $decoded->metadata[EntityMetadataProperties::NAMETAG]->getValue());

			//Exact boundary (512 entries) succeeds
			$boundaryMeta = [];
			for($i = 0; $i < 512; ++$i){
				$boundaryMeta[$i] = new ByteMetadataProperty(1);
			}
			$boundaryOut = new ByteBufferWriter();
			CommonTypes::putEntityMetadata($boundaryOut, $protocolId, $boundaryMeta);
			$boundaryDecoded = CommonTypes::getEntityMetadata(new ByteBufferReader($boundaryOut->getData()), $protocolId);
			self::assertCount(512, $boundaryDecoded);

			//Oversized count (513 entries) throws PacketDecodeException before reading items
			$oversized = new ByteBufferWriter();
			VarInt::writeUnsignedInt($oversized, ProtocolInfo::SET_ACTOR_DATA_PACKET);
			CommonTypes::putActorRuntimeId($oversized, 42);
			VarInt::writeUnsignedInt($oversized, 513);
			try{
				(new SetActorDataPacket())->decode(new ByteBufferReader($oversized->getData()), $protocolId);
				self::fail("Expected PacketDecodeException for oversized entity metadata on protocol $protocolId");
			}catch(PacketDecodeException $e){
				self::assertStringContainsString("List count exceeds allowed maximum", $e->getMessage());
			}
		}
	}
}
