import { useEffect, useRef, useState } from "react";
import Icon from "../icon";
import Avatar from "../user/Avatar";
import { ImageIcon } from "./PostIcons";
import TagHint from "./TagHint";
import useTagCheck from "../../hooks/useTagCheck";

const MAX_TEXT = 2000;
const MAX_BYTES = 2 * 1024 * 1024;
const TYPES = ["image/jpeg", "image/png"];

// Kotak "Tulis sesuatu untuk komunitas...". onSubmit({text,file}) -> Promise<boolean>
function PostComposer({
  communityId,
  avatar,
  username,
  busy,
  onSubmit,
  onInvalid,
}) {
  const tag = useTagCheck(communityId);
  const [open, setOpen] = useState(false);
  const [text, setText] = useState("");
  const [file, setFile] = useState(null);
  const [preview, setPreview] = useState("");
  const fileRef = useRef(null);
  const textRef = useRef(null);

  useEffect(() => () => preview && URL.revokeObjectURL(preview), [preview]);
  useEffect(() => {
    if (open) textRef.current?.focus();
  }, [open]);

  const reset = () => {
    setOpen(false);
    setText("");
    setFile(null);
    setPreview("");
    if (fileRef.current) fileRef.current.value = "";
  };

  // Validasi tipe dan ukuran di FE sebelum upload
  const pick = (e) => {
    const f = e.target.files?.[0];
    e.target.value = "";
    if (!f) return;
    if (!TYPES.includes(f.type)) {
      onInvalid("Foto posting harus berformat JPG atau PNG.");
      return;
    }
    if (f.size > MAX_BYTES) {
      onInvalid("Ukuran foto posting maksimal 2 MB.");
      return;
    }
    setFile(f);
    setPreview(URL.createObjectURL(f));
    setOpen(true);
  };

  const pickTag = (name) => {
    const h = tag.hint;
    if (!h) return;
    setText(
      `${text.slice(0, h.start)}@${name} ${text.slice(h.end)}`.slice(
        0,
        MAX_TEXT,
      ),
    );
    tag.clear();
    textRef.current?.focus();
  };

  const canSend = (text.trim() !== "" || file) && !busy;

  const send = async () => {
    if (!canSend) return;
    const ok = await onSubmit({ text, file });
    if (ok) reset();
  };

  const picker = (
    <input
      ref={fileRef}
      type="file"
      accept="image/jpeg,image/png"
      hidden
      onChange={pick}
    />
  );

  if (!open) {
    return (
      <section className="cm-composer">
        <Avatar src={avatar} name={username} size={40} />
        <button
          type="button"
          className="cm-compose-input"
          onClick={() => setOpen(true)}
        >
          Tulis sesuatu untuk komunitas...
        </button>
        <button
          type="button"
          className="cm-btn cm-photo-btn"
          onClick={() => fileRef.current?.click()}
        >
          <ImageIcon /> Foto
        </button>
        {picker}
      </section>
    );
  }

  return (
    <section className="cm-composer open">
      <Avatar src={avatar} name={username} size={40} />
      <div className="cm-compose-body">
        <div className="cm-compose-box">
          <textarea
            ref={textRef}
            value={text}
            maxLength={MAX_TEXT}
            placeholder="Tulis sesuatu untuk komunitas..."
            onChange={(e) => {
              setText(e.target.value);
              tag.check(e.target.value, e.target.selectionStart);
            }}
            onBlur={tag.clear}
          />
          <small>
            {text.length}/{MAX_TEXT.toLocaleString("id-ID")}
          </small>
        </div>
        <TagHint hint={tag.hint} onPick={pickTag} />

        {preview && (
          <div className="cm-compose-preview">
            <img src={preview} alt="Pratinjau foto" />
            <button
              type="button"
              aria-label="Hapus foto"
              onClick={() => {
                setFile(null);
                setPreview("");
              }}
            >
              <Icon name="x" size={14} />
            </button>
          </div>
        )}

        <div className="cm-compose-foot">
          <div className="cm-compose-pick">
            <button
              type="button"
              className="cm-btn cm-photo-btn"
              onClick={() => fileRef.current?.click()}
            >
              <ImageIcon /> Foto
            </button>
            <span className="cm-compose-hint">Maks. 1 foto, 2 MB</span>
          </div>
          <div className="cm-compose-actions">
            <button
              type="button"
              className="cm-btn"
              disabled={busy}
              onClick={reset}
            >
              Batal
            </button>
            <button
              type="button"
              className="cm-btn primary"
              disabled={!canSend}
              onClick={send}
            >
              {busy ? "Memposting..." : "Posting"}
            </button>
          </div>
        </div>
        {picker}
      </div>
    </section>
  );
}

export default PostComposer;
