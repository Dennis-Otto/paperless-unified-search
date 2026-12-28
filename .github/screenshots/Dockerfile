# The tools that finish the pictures of scripts/screenshots.sh, which
# scripts/screenshot-media.sh runs: ffmpeg makes the videos that the website plays in
# place of the animations and the pictures that show until they play, and oxipng
# shrinks every PNG without changing a pixel. Renovate keeps the image of Alpine
# current; ffmpeg and oxipng are those of its release.
FROM alpine:3.25@sha256:deacde40308b959536d03736c06b3d40e090189155a25fe244ec5c606cf9dc2e

RUN apk add --no-cache ffmpeg oxipng
