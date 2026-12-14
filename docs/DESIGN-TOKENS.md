# DESIGN TOKENS

Канонические значения. Любая переменная в CSS/JS/Figma ссылается на эти токены. Произвольные значения запрещены.

---

## 1. Colour — primitive (one-per-hue scale)

### Brand

| Token | Hex | Notes |
|-------|-----|-------|
| `--brand-900` | `#0B1F18` | Sidebar pressed |
| `--brand-800` | `#142B25` | Sidebar (base) |
| `--brand-700` | `#16845B` | **Primary** action |
| `--brand-600` | `#1A9B6B` | Primary hover |
| `--brand-500` | `#22C58B` | **Accent** / highlights |
| `--brand-300` | `#8FE1C1` | Secondary selected |
| `--brand-100` | `#DFF6EC` | Soft background for success toasts |
| `--brand-50`  | `#EEFAF4` | Row highlight |

### Neutrals (Gray)

| Token | Hex | Role |
|-------|-----|------|
| `--gray-900` | `#0F172A` | Text primary (light theme) |
| `--gray-800` | `#1F2937` | Heading |
| `--gray-700` | `#374151` | Text secondary |
| `--gray-600` | `#4B5563` | Muted text |
| `--gray-500` | `#6B7280` | Placeholder |
| `--gray-400` | `#9CA3AF` | Border strong |
| `--gray-300` | `#D1D5DB` | Border default |
| `--gray-200` | `#E5E7EB` | Divider |
| `--gray-100` | `#F3F4F6` | Row hover |
| `--gray-50`  | `#F8FAFC` | Table header bg |
| `--background` | `#F4F6F9` | Page background (light) |
| `--surface`    | `#FFFFFF` | Card surface (light) |

### Semantic

| Role | Hex | Use |
|------|-----|-----|
| `--success-600` | `#15803D` | PAID, in-stock |
| `--success-50`  | `#DCFCE7` | Soft background |
| `--warning-600` | `#B45309` | Partial, due soon |
| `--warning-50`  | `#FEF3C7` | Soft bg |
| `--danger-600`  | `#B91C1C` | Overdue debt, out-of-stock |
| `--danger-50`   | `#FEE2E2` | Soft bg |
| `--info-600`    | `#1D4ED8` | Informational |
| `--info-50`     | `#DBEAFE` | Soft bg |
| `--disabled-fg` | `#9CA3AF` | Text on disabled |
| `--disabled-bg` | `#F3F4F6` | Disabled bg |

### Contrast verified (WCAG)

| Pair | Ratio | Pass |
|------|-------|------|
| `--gray-900` on `--surface` | 15.8:1 | AAA |
| `--gray-700` on `--surface` | 8.9:1 | AAA |
| `--brand-700` on `--surface` | 4.72:1 | AA |
| `--brand-500` on `--brand-800` | 7.2:1 | AAA |
| `--danger-600` on `--danger-50` | 5.7:1 | AA |
| `--warning-600` on `--warning-50` | 4.8:1 | AA |

### Dark theme overrides

| Token | Dark value |
|-------|-----------|
| `--background` | `#0A1612` |
| `--surface`    | `#111D18` |
| `--surface-elevated` | `#142B25` |
| `--gray-900` → text primary | `#E6EDEB` |
| `--gray-700` → text secondary | `#B8C4C0` |
| `--brand-700` → primary | `#22C58B` (brighter for dark) |
| Borders | `#1F3A32` / `#294B40` |

## 2. Typography

Font-family stack:
```
"Inter", "Noto Sans", "Segoe UI", system-ui, sans-serif;
```

Fallback (таджикская типографика): Inter покрывает все нужные латино-кириллические + расширенные символы. Fallback — Noto Sans.

Scale:

| Token | Size / LH / Weight | Use |
|-------|--------------------|-----|
| `text-display` | 32 / 40 / 700 | Marketing hero |
| `text-h1` | 24 / 32 / 700 | Page title |
| `text-h2` | 20 / 28 / 600 | Section |
| `text-h3` | 16 / 24 / 600 | Card title |
| `text-body` | 14 / 20 / 400 | Default |
| `text-body-md` | 14 / 20 / 500 | Form labels |
| `text-sm` | 13 / 18 / 400 | Secondary |
| `text-xs` | 12 / 16 / 500 | Badge / caption |
| `text-num` | 14 / 20 / 500, `font-feature-settings:"tnum"` | Money |
| `text-num-lg` | 20 / 28 / 600, tnum | KPI |
| `text-num-xl` | 28 / 36 / 700, tnum | Dashboard primary |

## 3. Spacing

Base: 4 px.

| Token | px |
|-------|----|
| `--s-0` | 0 |
| `--s-1` | 4 |
| `--s-2` | 8 |
| `--s-3` | 12 |
| `--s-4` | 16 |
| `--s-5` | 20 |
| `--s-6` | 24 |
| `--s-8` | 32 |
| `--s-10` | 40 |
| `--s-12` | 48 |
| `--s-16` | 64 |

Component padding standards:
- Button: `--s-2 --s-4`
- Input: `--s-3 --s-3`
- Card: `--s-4` (mobile) / `--s-5` (desktop)
- Table row: `--s-3 --s-4`

## 4. Radius

| Token | px | Use |
|-------|----|-----|
| `--r-xs` | 4 | Chip / badge |
| `--r-sm` | 6 | Input / small button |
| `--r-md` | 8 | Button / card |
| `--r-lg` | 12 | Modal / drawer |
| `--r-xl` | 16 | KPI card |
| `--r-full` | 999 | Pill, avatar |

## 5. Shadows

| Token | CSS |
|-------|-----|
| `--sh-1` | `0 1px 2px rgba(15,23,42,.06)` |
| `--sh-2` | `0 2px 8px rgba(15,23,42,.08)` |
| `--sh-3` | `0 8px 24px rgba(15,23,42,.10)` |
| `--sh-4` | `0 24px 48px rgba(15,23,42,.14)` |
| `--sh-focus` | `0 0 0 3px rgba(34,197,139,.35)` |

Dark: shadows lose impact; replace with 1px border at `--brand-800`.

## 6. Breakpoints

| Name | min-width |
|------|-----------|
| `xs` | 0 (mobile first) |
| `sm` | 480 |
| `md` | 768 |
| `lg` | 1024 |
| `xl` | 1280 |
| `2xl` | 1536 |
| `crm-desktop` | 1366 (target) |
| `crm-wide` | 1920 (target) |

Mini App ограничен `xs`–`sm`. Super Admin — `lg`+ (без мобильной версии). CRM: `md`+ полноценно, `xs`–`sm` — read-only mobile view с перенаправлением в Mini App для активных действий.

## 7. Z-index

| Token | Value | Use |
|-------|-------|-----|
| `--z-base` | 0 | content |
| `--z-sticky` | 100 | sticky header |
| `--z-dropdown` | 1000 | select / autocomplete |
| `--z-drawer` | 1100 | side drawer |
| `--z-modal` | 1200 | dialog |
| `--z-toast` | 1300 | toast stack |
| `--z-tooltip` | 1400 | tooltip |
| `--z-max` | 9999 | critical blocking overlay |

## 8. Animation

| Token | Duration | Easing |
|-------|----------|--------|
| `--dur-micro` | 120 ms | `cubic-bezier(.2,0,0,1)` |
| `--dur-std` | 200 ms | same |
| `--dur-lg` | 320 ms | same |
| `--dur-overlay` | 200 ms | ease-out |

`prefers-reduced-motion`: все анимации → 0.

## 9. Focus states

- Border: `2px solid --brand-500`
- Outline offset: 2 px
- Box-shadow: `--sh-focus`
- На светлом фоне focus-ring заметен; на тёмном — `--brand-300`.

## 10. Icons

- Иконки — `Lucide` (stroke 1.5, 20 × 20 по умолчанию).
- Монохромные; цвет наследуется из `currentColor`.
- Никакие иконки не несут самостоятельного смысла без текста — `aria-label` обязателен.

## 11. Elevation preset

| Layer | Z | Shadow | Radius |
|-------|---|--------|--------|
| Page | 0 | none | 0 |
| Card | 1 | `--sh-1` | `--r-md` |
| Elevated card | 2 | `--sh-2` | `--r-lg` |
| Dropdown | 3 | `--sh-3` | `--r-md` |
| Modal | 4 | `--sh-4` | `--r-lg` |

## 12. Density presets

| Preset | Row height | Base font |
|--------|------------|-----------|
| `comfy` (default) | 48 px | 14 px |
| `compact` (reports) | 40 px | 13 px |
| `mobile` | 56 px (thumb target) | 14 px |

User-selectable only in CRM (persist in `users.preferences.density`).
