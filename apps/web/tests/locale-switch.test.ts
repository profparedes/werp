import assert from "node:assert/strict";
import { test } from "node:test";
import { QueryClient } from "@tanstack/react-query";

import { i18n } from "../src/i18n/config";
import {
  changeUserLocale,
  hasPendingLocaleChange,
  LocalePersistenceError,
} from "../src/i18n/resolve-locale";
import { invalidateLocalizedQueries, queryClient, queryKeys } from "../src/lib/query-client";

type TestStorage = Pick<Storage, "getItem" | "setItem">;

interface LocaleTestGlobals {
  window?: { localStorage: TestStorage };
}

const globalWithWindow = globalThis as unknown as LocaleTestGlobals;

async function withFakeWindow(localStorage: TestStorage, run: () => Promise<void>): Promise<void> {
  const previousWindow = globalWithWindow.window;
  globalWithWindow.window = { localStorage };

  try {
    await run();
  } finally {
    if (previousWindow === undefined) {
      delete globalWithWindow.window;
    } else {
      globalWithWindow.window = previousWindow;
    }
    await i18n.changeLanguage("pt-BR");
  }
}

function createMemoryStorage(): { storage: TestStorage; data: Map<string, string> } {
  const data = new Map<string, string>();
  return {
    data,
    storage: {
      getItem: (key: string) => data.get(key) ?? null,
      setItem: (key: string, value: string) => {
        data.set(key, value);
      },
    },
  };
}

test("requires an authenticated user and a different draft locale to enable save", () => {
  assert.equal(hasPendingLocaleChange("user-1", "pt-BR", "en"), true);
  assert.equal(hasPendingLocaleChange("user-1", "en", "pt-BR"), true);
  assert.equal(hasPendingLocaleChange("user-1", "pt-BR", "pt-BR"), false);
  assert.equal(hasPendingLocaleChange(null, "pt-BR", "en"), false);
  assert.equal(hasPendingLocaleChange(undefined, "pt-BR", "en"), false);
  assert.equal(hasPendingLocaleChange("", "pt-BR", "en"), false);
});

test("invalidates localized queries while keeping auth/session queries untouched", async () => {
  const client = new QueryClient();
  const settingsKey = queryKeys.settings.modules();
  const catalogKey = queryKeys.catalog.all;
  const dashboardKey = queryKeys.dashboard.indicators();
  const authKey = queryKeys.auth.me();

  client.setQueryData(settingsKey, [{ key: "projects", label: "Projetos" }]);
  client.setQueryData(catalogKey, { data: [] });
  client.setQueryData(dashboardKey, { data: {} });
  client.setQueryData(authKey, { user: { id: "user-1" } });

  await invalidateLocalizedQueries(client);

  assert.equal(client.getQueryState(settingsKey)?.isInvalidated, true);
  assert.equal(client.getQueryState(catalogKey)?.isInvalidated, true);
  assert.equal(client.getQueryState(dashboardKey)?.isInvalidated, true);
  assert.equal(client.getQueryState(authKey)?.isInvalidated, false);
  assert.deepEqual(client.getQueryData(authKey), { user: { id: "user-1" } });
});

test("does not change the displayed language when persistence fails", async () => {
  await i18n.changeLanguage("pt-BR");
  const blockedStorage: TestStorage = {
    getItem: () => null,
    setItem: () => {
      throw new Error("storage blocked");
    },
  };

  await withFakeWindow(blockedStorage, async () => {
    await assert.rejects(
      () => changeUserLocale("user-1", "en"),
      (error: unknown) => error instanceof LocalePersistenceError,
    );
    assert.equal(i18n.resolvedLanguage ?? i18n.language, "pt-BR");
  });
});

test("saves the preference, applies the new locale and invalidates localized caches", async () => {
  await i18n.changeLanguage("pt-BR");
  const { storage, data } = createMemoryStorage();
  queryClient.setQueryData(queryKeys.settings.modules(), [{ key: "projects", label: "Projetos" }]);

  try {
    await withFakeWindow(storage, async () => {
      const applied = await changeUserLocale("user-1", "en");

      assert.equal(applied, "en");
      assert.equal(data.get("werp.locale.user-1"), "en");
      assert.equal(i18n.resolvedLanguage ?? i18n.language, "en");
      assert.equal(i18n.t("settings.language.save"), "Save");
      assert.equal(i18n.t("settings.language.saving"), "Saving...");
      assert.equal(i18n.t("settings.language.saved"), "Language saved.");
      assert.equal(queryClient.getQueryState(queryKeys.settings.modules())?.isInvalidated, true);
    });
  } finally {
    queryClient.clear();
  }
});
