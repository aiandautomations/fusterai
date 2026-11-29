import { useRef } from 'react';
import { PaperclipIcon, XIcon } from 'lucide-react';

const MAX_BYTES = 20 * 1024 * 1024; // matches StoreThreadRequest (attachments.* max:20480 KB)

interface Props {
    files: File[];
    onChange: (files: File[]) => void;
}

/** Paperclip button plus the list of files chosen for the reply. */
export default function AttachmentPicker({ files, onChange }: Props) {
    const inputRef = useRef<HTMLInputElement>(null);

    function add(list: FileList | null) {
        const picked = Array.from(list ?? []);
        const tooBig = picked.filter((f) => f.size > MAX_BYTES);
        if (tooBig.length) alert(`These files are larger than 20 MB and were not added: ${tooBig.map((f) => f.name).join(', ')}`);
        onChange([...files, ...picked.filter((f) => f.size <= MAX_BYTES)]);
        if (inputRef.current) inputRef.current.value = '';
    }

    return (
        <div className="flex items-center gap-1.5 flex-wrap min-w-0">
            <button
                type="button"
                onClick={() => inputRef.current?.click()}
                title="Attach files"
                className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-muted-foreground hover:text-foreground hover:bg-muted/60 transition-colors"
            >
                <PaperclipIcon className="h-4 w-4" />
            </button>
            <input ref={inputRef} type="file" multiple className="hidden" onChange={(e) => add(e.target.files)} />
            {files.map((file, i) => (
                <span
                    key={`${file.name}-${i}`}
                    className="inline-flex items-center gap-1 max-w-[12rem] rounded-md border border-border bg-muted/40 px-2 py-0.5 text-[11px]"
                >
                    <span className="truncate">{file.name}</span>
                    <button
                        type="button"
                        onClick={() => onChange(files.filter((_, idx) => idx !== i))}
                        className="text-muted-foreground hover:text-foreground"
                        aria-label={`Remove ${file.name}`}
                    >
                        <XIcon className="h-3 w-3" />
                    </button>
                </span>
            ))}
        </div>
    );
}
