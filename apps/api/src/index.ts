import Fastify from "fastify";
import { PACKAGE_NAME as sharedTypesPackage } from "@werp/shared-types";
import { PACKAGE_NAME as dynamicSchemaPackage } from "@werp/dynamic-schema";

const app = Fastify({ logger: true });

app.get("/health", async () => {
  return {
    status: "ok",
    packages: [sharedTypesPackage, dynamicSchemaPackage],
  };
});

const port = Number(process.env.PORT ?? 3333);

app
  .listen({ port, host: "0.0.0.0" })
  .catch((err) => {
    app.log.error(err);
    process.exit(1);
  });
