APP_ID := otp_share
VERSION := $(shell grep -oPm1 '(?<=<version>)[^<]+' appinfo/info.xml)
BUILD_DIR := build
STAGE := $(BUILD_DIR)/$(APP_ID)

.PHONY: build release test clean

build:
	npm ci
	npm run build

test:
	phpunit

release: build
	rm -rf $(STAGE) $(BUILD_DIR)/$(APP_ID)-$(VERSION).tar.gz
	mkdir -p $(STAGE)
	cp -r appinfo lib templates js css img $(STAGE)/
	cp README.md CHANGELOG.md LICENSE $(STAGE)/
	tar -czf $(BUILD_DIR)/$(APP_ID)-$(VERSION).tar.gz -C $(BUILD_DIR) $(APP_ID)
	@echo "Built $(BUILD_DIR)/$(APP_ID)-$(VERSION).tar.gz"

clean:
	rm -rf $(BUILD_DIR)
