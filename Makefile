# WordPress.org upload archive. The zip root is the plugin folder bobuild/.
PLUGIN  := bobuild
VERSION := $(shell awk -F': ' '/^ \* Version:/{print $$2; exit}' bobuild.php)
DIST    := dist
STAGE   := $(DIST)/stage/$(PLUGIN)
ZIP     := $(DIST)/$(PLUGIN)-$(VERSION).zip

.PHONY: dist clean

dist:
	rm -rf $(DIST)/stage
	mkdir -p $(STAGE)
	rsync -a --exclude '.DS_Store' \
		bobuild.php uninstall.php readme.txt LICENSE README.md \
		includes libraries \
		$(STAGE)/
	cd $(DIST)/stage && zip -qr -X ../$(PLUGIN)-$(VERSION).zip $(PLUGIN)
	rm -rf $(DIST)/stage
	@echo $(ZIP)

clean:
	rm -rf $(DIST)
