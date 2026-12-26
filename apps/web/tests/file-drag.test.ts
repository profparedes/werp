import assert from "node:assert/strict";
import { test } from "node:test";

import {
  parseWerpFileDragPayload,
  readWerpFileDrop,
  serializeWerpFileDragPayload,
  WERP_FILE_DRAG_MIME,
  type WerpFileDragPayload,
} from "../src/lib/file-drag";

const validPayload: WerpFileDragPayload = {
  fileId: "file-123",
  name: "certificado-soldador.pdf",
  mimeType: "application/pdf",
  sizeBytes: 2048,
  folderId: "folder-456",
};

function fakeTransfer(rawInternal: string | null, files: File[] = []): DataTransfer {
  const data = new Map<string, string>();
  if (rawInternal !== null) data.set(WERP_FILE_DRAG_MIME, rawInternal);

  return {
    types: [
      ...(rawInternal !== null ? [WERP_FILE_DRAG_MIME] : []),
      ...(files.length > 0 ? ["Files"] : []),
    ],
    getData: (type: string) => data.get(type) ?? "",
    files,
  } as unknown as DataTransfer;
}

test("serializes and parses the internal WERP drag payload", () => {
  const raw = serializeWerpFileDragPayload(validPayload);
  assert.deepEqual(parseWerpFileDragPayload(raw), validPayload);
});

test("rejects malformed or incomplete internal payloads", () => {
  const invalidRawValues: Array<string | null | undefined> = [
    "",
    null,
    undefined,
    "{",
    "[]",
    "null",
    JSON.stringify({ ...validPayload, fileId: "" }),
    JSON.stringify({ ...validPayload, name: "   " }),
    JSON.stringify({ ...validPayload, mimeType: 123 }),
    JSON.stringify({ ...validPayload, sizeBytes: -1 }),
    JSON.stringify({ ...validPayload, sizeBytes: "2048" }),
    JSON.stringify({ ...validPayload, folderId: 99 }),
    JSON.stringify({ ...validPayload, extra: "ignored-is-okay" }),
  ];

  for (const raw of invalidRawValues.slice(0, 12)) {
    assert.equal(parseWerpFileDragPayload(raw), null, `expected null for ${String(raw)}`);
  }

  assert.deepEqual(parseWerpFileDragPayload(invalidRawValues[12]), validPayload);
  assert.deepEqual(parseWerpFileDragPayload(JSON.stringify({ ...validPayload, folderId: null })), {
    ...validPayload,
    folderId: null,
  });
});

test("distinguishes internal drags, external OS files and empty drops", () => {
  const internal = readWerpFileDrop(fakeTransfer(serializeWerpFileDragPayload(validPayload)));
  assert.equal(internal.kind, "internal");
  assert.deepEqual(internal.kind === "internal" ? internal.payload : null, validPayload);

  const externalFile = {} as File;
  const external = readWerpFileDrop(fakeTransfer(null, [externalFile]));
  assert.equal(external.kind, "external");
  assert.deepEqual(external.kind === "external" ? external.files : [], [externalFile]);

  // Valid internal payload wins even if the browser also exposes files.
  const both = readWerpFileDrop(
    fakeTransfer(serializeWerpFileDragPayload(validPayload), [externalFile]),
  );
  assert.equal(both.kind, "internal");

  // Malformed internal payload falls back to external files, or none.
  assert.equal(readWerpFileDrop(fakeTransfer("{bad", [externalFile])).kind, "external");
  assert.equal(readWerpFileDrop(fakeTransfer("{bad")).kind, "none");
  assert.equal(readWerpFileDrop(null).kind, "none");
});
