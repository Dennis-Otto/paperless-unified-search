# The tools that finish the pictures of scripts/screenshots.sh, which
# scripts/screenshot-media.sh runs: ffmpeg makes the videos that the website plays in
# place of the animations and the pictures that show until they play, and oxipng
# shrinks every PNG without changing a pixel. Renovate keeps the image of Alpine
# current; ffmpeg and oxipng are those of its release.
FROM alpine:3.25@sha256:69447917796609cfd4bc55d0e4989e311549510ca3c5ee4eb768e25dce5f78bc

RUN apk add --no-cache ffmpeg oxipng
