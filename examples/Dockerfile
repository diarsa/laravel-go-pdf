# Example production Laravel image; build from a complete package distribution.
FROM php:8.4-cli-alpine
WORKDIR /app
COPY --chown=10001:10001 . /app
USER 10001:10001
# The application's own PHP extensions, web server and Composer dependencies
# should be installed by its normal build; no PDF renderer dependency is needed.
CMD ["php", "artisan", "go-pdf:doctor"]
