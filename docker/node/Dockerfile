# Next.js (App Router, TypeScript) – serveur de développement
FROM node:22-alpine

RUN apk add --no-cache libc6-compat
WORKDIR /app

ENV NEXT_TELEMETRY_DISABLED=1
USER node

EXPOSE 3000
CMD ["npm", "run", "dev"]
