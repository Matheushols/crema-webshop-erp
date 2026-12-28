#!/bin/sh
set -e
php "${ERP_ROOT:-/app}/bin/erp" seed
exec "$@"
