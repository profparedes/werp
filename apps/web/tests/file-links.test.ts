import assert from "node:assert/strict";
import { test } from "node:test";
import type { ModuleKey } from "@werp/shared-types";

import { resolveFileLinkOpenTarget } from "../src/lib/file-link-target";

test("resolves a details target only for non-deleted links of known modules", () => {
  assert.deepEqual(
    resolveFileLinkOpenTarget({
      entity_type: "operational",
      entity_id: "op-123",
      entity_label: "João Silva (Esmerilhador) · matrícula OP-001",
    }),
    { moduleKey: "operational", recordId: "op-123" },
  );

  assert.deepEqual(
    resolveFileLinkOpenTarget({
      entity_type: "rqs",
      entity_id: "  rqs-456  ",
      entity_label: "Carlos Pereira (S-123) — RQS-001",
    }),
    { moduleKey: "rqs", recordId: "rqs-456" },
  );
});

test("ignores deleted links, legacy module keys and blank record ids", () => {
  assert.equal(
    resolveFileLinkOpenTarget({
      entity_type: "rqs",
      entity_id: "rqs-456",
      entity_label: null,
    }),
    null,
  );
  assert.equal(
    resolveFileLinkOpenTarget({
      entity_type: "rqs",
      entity_id: "rqs-456",
      entity_label: "   ",
    }),
    null,
  );
  assert.equal(
    resolveFileLinkOpenTarget({
      entity_type: "welders" as unknown as ModuleKey,
      entity_id: "welder-1",
      entity_label: "Legacy Welder",
    }),
    null,
  );
  assert.equal(
    resolveFileLinkOpenTarget({
      entity_type: "rqs",
      entity_id: "   ",
      entity_label: "RQS-001",
    }),
    null,
  );
});
