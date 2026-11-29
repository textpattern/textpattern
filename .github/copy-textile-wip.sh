#!/bin/sh

AUTHOR="textile";
REPO="php-textile";
EXTRACT="textpattern/vendors/Netcarver/Textile";

curl https://api.github.com/repos/"$AUTHOR"/"$REPO"/releases/latest | grep "tarball_url" | cut -d : -f 2,3 | tr -d \","[:blank:]" | curl | tar xz --strip=4 --directory=$EXTRACT $REPO-*/src/Netcarver/Textile