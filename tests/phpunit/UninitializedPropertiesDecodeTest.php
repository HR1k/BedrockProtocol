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
use pocketmine\math\Vector2;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\serializer\BitSet;
use pocketmine\network\mcpe\protocol\types\InputMode;
use pocketmine\network\mcpe\protocol\types\InteractionMode;
use pocketmine\network\mcpe\protocol\types\inventory\FullContainerName;
use pocketmine\network\mcpe\protocol\types\inventory\ItemStack;
use pocketmine\network\mcpe\protocol\types\inventory\ItemStackWrapper;
use pocketmine\network\mcpe\protocol\types\login\clientdata\ClientData;
use pocketmine\network\mcpe\protocol\types\PlayerAuthInputFlags;
use pocketmine\network\mcpe\protocol\types\PlayMode;
use pocketmine\network\mcpe\protocol\types\TextureShiftAction;

final class UninitializedPropertiesDecodeTest extends TestCase{

	public function testClientData12665Field() : void{
		$clientData = new ClientData();
		self::assertSame(0, $clientData->TextFilteringDebugTimeoutMilliSeconds);
		$clientData->TextFilteringDebugTimeoutMilliSeconds = 5000;
		self::assertSame(5000, $clientData->TextFilteringDebugTimeoutMilliSeconds);
	}

	public function testClientboundTextureShiftEmptyStepsDecode() : void{
		$pk = ClientboundTextureShiftPacket::create(
			TextureShiftAction::INITIALIZE,
			"collection",
			"stepA",
			"stepB",
			[],
			0,
			100,
			true
		);
		$out = new ByteBufferWriter();
		$pk->encode($out, ProtocolInfo::CURRENT_PROTOCOL);

		$decoded = new ClientboundTextureShiftPacket();
		$decoded->decode(new ByteBufferReader($out->getData()), ProtocolInfo::CURRENT_PROTOCOL);
		self::assertSame([], $decoded->getAllSteps());
	}

	public function testStructureTemplateDataResponseNullNbtDecode() : void{
		$pk = StructureTemplateDataResponsePacket::create("missing_structure", null, StructureTemplateDataResponsePacket::TYPE_FAILURE);
		$out = new ByteBufferWriter();
		$pk->encode($out, ProtocolInfo::CURRENT_PROTOCOL);

		$decoded = new StructureTemplateDataResponsePacket();
		$decoded->decode(new ByteBufferReader($out->getData()), ProtocolInfo::CURRENT_PROTOCOL);
		self::assertNull($decoded->nbt);
		self::assertSame(StructureTemplateDataResponsePacket::TYPE_FAILURE, $decoded->responseType);
	}

	public function testBiomeDefinitionListEmptyDecode() : void{
		$pk = BiomeDefinitionListPacket::create([], []);
		$out = new ByteBufferWriter();
		$pk->encode($out, ProtocolInfo::CURRENT_PROTOCOL);

		$decoded = new BiomeDefinitionListPacket();
		$decoded->decode(new ByteBufferReader($out->getData()), ProtocolInfo::CURRENT_PROTOCOL);
		self::assertSame([], $decoded->getDefinitionData());
		self::assertSame([], $decoded->getStrings());
		self::assertNull($decoded->getLegacyDefinitions());
	}

	public function testMobArmorEquipmentLegacyDecode() : void{
		$nullItem = ItemStackWrapper::legacy(ItemStack::null());
		$pk = MobArmorEquipmentPacket::create(1, $nullItem, $nullItem, $nullItem, $nullItem, $nullItem);
		$out = new ByteBufferWriter();
		$pk->encode($out, ProtocolInfo::PROTOCOL_1_20_0);

		$decoded = new MobArmorEquipmentPacket();
		$decoded->decode(new ByteBufferReader($out->getData()), ProtocolInfo::PROTOCOL_1_20_0);
		self::assertTrue($decoded->body->getItemStack()->isNull());
	}

	public function testSetActorMotionLegacyDecode() : void{
		$pk = SetActorMotionPacket::create(42, new Vector3(0.0, 1.0, 0.0), 99);
		$out = new ByteBufferWriter();
		$pk->encode($out, ProtocolInfo::PROTOCOL_1_20_0);

		$decoded = new SetActorMotionPacket();
		$decoded->decode(new ByteBufferReader($out->getData()), ProtocolInfo::PROTOCOL_1_20_0);
		self::assertSame(0, $decoded->tick);
	}

	public function testPlayerAuthInputLegacyDecode() : void{
		$pk = PlayerAuthInputPacket::create(
			new Vector3(0.0, 64.0, 0.0),
			0.0,
			0.0,
			0.0,
			0.0,
			0.0,
			new BitSet(PlayerAuthInputFlags::NUMBER_OF_FLAGS),
			InputMode::MOUSE_KEYBOARD,
			PlayMode::NORMAL,
			InteractionMode::CROSSHAIR,
			null,
			new Vector2(0.0, 0.0),
			1,
			new Vector3(0.0, 0.0, 0.0),
			null,
			null,
			null,
			null,
			0.0,
			0.0,
			new Vector3(0.0, 0.0, 0.0),
			new Vector2(0.0, 0.0)
		);

		foreach([ProtocolInfo::PROTOCOL_1_20_0, ProtocolInfo::PROTOCOL_1_21_40] as $protocolId){
			$out = new ByteBufferWriter();
			$pk->encode($out, $protocolId);

			$decoded = new PlayerAuthInputPacket();
			$decoded->decode(new ByteBufferReader($out->getData()), $protocolId);
			self::assertEquals(new Vector2(0.0, 0.0), $decoded->getInteractRotation());
			self::assertEquals(new Vector3(0.0, 0.0, 0.0), $decoded->getCameraOrientation());
			self::assertEquals(new Vector2(0.0, 0.0), $decoded->getRawMove());
		}
	}

	public function testPlayerVideoCaptureStopDecode() : void{
		$pk = PlayerVideoCapturePacket::createStopRecording();
		$out = new ByteBufferWriter();
		$pk->encode($out, ProtocolInfo::CURRENT_PROTOCOL);

		$decoded = new PlayerVideoCapturePacket();
		$decoded->decode(new ByteBufferReader($out->getData()), ProtocolInfo::CURRENT_PROTOCOL);
		self::assertFalse($decoded->isRecording());
		self::assertNull($decoded->getFrameRate());
		self::assertNull($decoded->getFilePrefix());
	}

	public function testDisconnectLegacyDecode() : void{
		$pk = DisconnectPacket::create(0, "bye", null);
		$out = new ByteBufferWriter();
		$pk->encode($out, ProtocolInfo::PROTOCOL_1_20_0);

		$decoded = new DisconnectPacket();
		$decoded->decode(new ByteBufferReader($out->getData()), ProtocolInfo::PROTOCOL_1_20_0);
		self::assertSame(0, $decoded->reason);
		self::assertSame("bye", $decoded->message);
		self::assertNull($decoded->filteredMessage);
	}

	public function testInventorySlotLegacyDecode() : void{
		$nullItem = ItemStackWrapper::legacy(ItemStack::null());
		$pk = InventorySlotPacket::create(0, 1, new FullContainerName(0, null), 0, $nullItem, $nullItem);
		$out = new ByteBufferWriter();
		$pk->encode($out, ProtocolInfo::PROTOCOL_1_20_0);

		$decoded = new InventorySlotPacket();
		$decoded->decode(new ByteBufferReader($out->getData()), ProtocolInfo::PROTOCOL_1_20_0);
		self::assertNull($decoded->containerName);
		self::assertSame(0, $decoded->dynamicContainerSize);
		self::assertNull($decoded->storage);
	}
}
