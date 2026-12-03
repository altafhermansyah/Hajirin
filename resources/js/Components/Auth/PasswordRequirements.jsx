import { Check, Circle } from 'lucide-react';

const RULES = [
    { key: 'length', label: 'Minimal 8 karakter', test: (v) => v.length >= 8 },
    { key: 'mixed', label: 'Huruf besar & kecil', test: (v) => /[A-Z]/.test(v) && /[a-z]/.test(v) },
    { key: 'number', label: 'Minimal 1 angka', test: (v) => /\d/.test(v) },
    { key: 'symbol', label: 'Minimal 1 simbol (!@#$...)', test: (v) => /[^A-Za-z0-9]/.test(v) },
];

export default function PasswordRequirements({ password = '' }) {
    const value = String(password || '');

    return (
        <ul
            aria-label="Syarat kata sandi"
            className="mt-2 grid grid-cols-2 gap-x-3 gap-y-1 text-[11px]"
        >
            {RULES.map((rule) => {
                const met = value.length > 0 && rule.test(value);
                return (
                    <li
                        key={rule.key}
                        className={`flex items-center gap-1.5 transition-colors ${
                            met ? 'text-emerald-700 font-medium' : 'text-slate-500'
                        }`}
                    >
                        {met ? (
                            <Check className="size-3 shrink-0 text-emerald-600" aria-hidden="true" />
                        ) : (
                            <Circle className="size-2.5 shrink-0 text-slate-300" aria-hidden="true" />
                        )}
                        <span>{rule.label}</span>
                    </li>
                );
            })}
        </ul>
    );
}
