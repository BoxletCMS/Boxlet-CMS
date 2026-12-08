-- AN ADDRESS TO SEND ONE PICTURE TO, FROM THE OWNER'S OWN COMPUTER (PLAN.md D-303; the owner,
-- 2026-12-08: "slanja slika u media library", from the computer). A model cannot carry a file's
-- bytes in a tool call: start_upload gives it an address, and the client's own shell sends the
-- file there with curl, the bytes never passing through the model.
--
-- The address works once, for a few minutes, for the key that asked for it and only while that
-- key may still write. Kept as a keyed hash, as a key is: the database never holds one that
-- works. used_at set, and it opens nothing again; rows past their time are deleted as new ones
-- are made.
CREATE TABLE mcp_uploads (
    id {{pk}},
    key_id INTEGER NOT NULL,
    token_hash VARCHAR(64) NOT NULL,
    filename VARCHAR(190) NOT NULL,
    alt VARCHAR(500) NOT NULL,
    locale VARCHAR(12) NOT NULL,
    expires_at VARCHAR(19) NOT NULL,
    used_at VARCHAR(19) NULL,
    created_at VARCHAR(19) NOT NULL
);

CREATE UNIQUE INDEX mcp_uploads_token ON mcp_uploads (token_hash);
