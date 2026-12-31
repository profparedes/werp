import assert from "node:assert/strict";
import { test } from "node:test";

import {
  legacyRedirectTarget,
  legacyRoutes,
  modulePath,
  routePattern,
  routes,
} from "../src/lib/routes";

test("exposes the canonical English route map and reserved permissions route", () => {
  assert.deepEqual(routes, {
    dashboard: "/",
    timeline: "/timeline",
    login: "/login",
    settings: "/settings",
    files: "/files",
    modules: "/modules",
    module: "/modules/:moduleKey",
    permissions: "/permissions",
    notFound: "*",
  });

  assert.deepEqual(legacyRoutes, {
    login: "/entrar",
    settings: "/configuracoes",
    files: "/arquivos",
    modules: "/modulos",
    module: "/modulos/:moduleKey",
  });
});

test("builds module paths and optional record deep links", () => {
  assert.equal(modulePath("rqs"), "/modules/rqs");
  assert.equal(modulePath(" inspections "), "/modules/inspections");
  assert.equal(
    modulePath("joints", { recordId: "record-123" }),
    "/modules/joints?record=record-123",
  );
  assert.equal(modulePath("joints", { recordId: "  " }), "/modules/joints");
  assert.equal(modulePath("joints", { recordId: null }), "/modules/joints");
  assert.equal(modulePath("joints", { recordId: "a b&c" }), "/modules/joints?record=a+b%26c");
});

test("converts absolute route paths into nested router patterns", () => {
  assert.equal(routePattern(routes.timeline), "timeline");
  assert.equal(routePattern(routes.module), "modules/:moduleKey");
  assert.equal(routePattern(routes.notFound), "*");
  assert.equal(routePattern(legacyRoutes.login), "entrar");
  assert.equal(routePattern(legacyRoutes.module), "modulos/:moduleKey");
});

test("redirects legacy static URLs preserving query string and hash", () => {
  assert.equal(legacyRedirectTarget({ pathname: "/entrar", search: "", hash: "" }), "/login");
  assert.equal(
    legacyRedirectTarget({ pathname: "/configuracoes", search: "?tab=modules", hash: "#top" }),
    "/settings?tab=modules#top",
  );
  assert.equal(
    legacyRedirectTarget({ pathname: "/configuracoes/", search: "?tab=language", hash: "" }),
    "/settings?tab=language",
  );
  assert.equal(
    legacyRedirectTarget({ pathname: "/arquivos", search: "?folder=abc", hash: "#files" }),
    "/files?folder=abc#files",
  );
  assert.equal(
    legacyRedirectTarget({ pathname: "/entrar", search: "next=%2Ffiles", hash: "#form" }),
    "/login?next=%2Ffiles#form",
  );
});

test("redirects legacy module URLs to canonical module paths", () => {
  assert.equal(
    legacyRedirectTarget({ pathname: "/modulos/joints", search: "", hash: "" }),
    "/modules/joints",
  );
  assert.equal(
    legacyRedirectTarget({
      pathname: "/modulos/joints",
      search: "?record=abc-123&filter=approved",
      hash: "#details",
    }),
    "/modules/joints?record=abc-123&filter=approved#details",
  );
  assert.equal(
    legacyRedirectTarget({ pathname: "/modulos/rqs/", search: "?record=1", hash: "" }),
    "/modules/rqs?record=1",
  );
  assert.equal(
    legacyRedirectTarget({ pathname: "/modulos", search: "?page=2", hash: "#top" }),
    "/?page=2#top",
  );
  assert.equal(legacyRedirectTarget({ pathname: "/modulos/", search: "", hash: "" }), "/");
});

test("ignores canonical and unknown paths during legacy redirect resolution", () => {
  for (const pathname of [
    "/",
    "/login",
    "/settings",
    "/files",
    "/modules/joints",
    "/permissions",
    "/desconhecido",
    "/modulos/joints/extra",
    "/configuracoes/extra",
  ]) {
    assert.equal(legacyRedirectTarget({ pathname, search: "?x=1", hash: "#y" }), null, pathname);
  }
});
