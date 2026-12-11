# Next.js (App Router, TypeScript) – serveur de développement
FROM node:22-alpine

RUN apk add --no-cache libc6-compat
WORKDIR /app

# Le volume nommé node_modules hérite de ce propriétaire à sa création :
# sans cela il appartient à root et npm (utilisateur node) ne peut pas y écrire.
RUN mkdir -p /app/node_modules /app/.next && chown -R node:node /app

ENV NEXT_TELEMETRY_DISABLED=1
USER node

EXPOSE 3000
CMD ["npm", "run", "dev"]
