-- v14.9: a photo in a Farm World private message (file name inside storage/dm/, deleted with the conversation). Safe to run again.
ALTER TABLE `world_dm` ADD COLUMN IF NOT EXISTS `photo` VARCHAR(64) NULL DEFAULT NULL;
