/* ===========================================================================
 * Obsidian-style Live Preview editor built on CodeMirror 6.
 *
 * Markdown stays the source of truth, while inline decorations:
 *   - hide syntax characters (#, **, *, `, >, [], () ...),
 *   - reveal them again only on the line where the cursor is,
 *   - apply real formatting (bold, italic, headings, etc.).
 *
 * Loaded from an ESM CDN. If the CDN is unavailable, app.js falls back to a
 * plain textarea (window.LiveEditorReady resolves to {available:false}).
 * ======================================================================== */

window.LiveEditorReady = (async () => {
  try {
    const [
      { EditorState },
      { EditorView, keymap, drawSelection, highlightActiveLine, ViewPlugin, Decoration, WidgetType },
      { syntaxTree, Language, defineLanguageFacet },
      { history, defaultKeymap, historyKeymap, indentWithTab },
      { parser, GFM },
    ] = await Promise.all([
      import('@codemirror/state'),
      import('@codemirror/view'),
      import('@codemirror/language'),
      import('@codemirror/commands'),
      import('@lezer/markdown'),
    ]);

    /* --- Markdown language (with GFM: strikethrough, tables, task lists) --- */
    const mdData = defineLanguageFacet({});
    const mdLanguage = new Language(mdData, parser.configure([GFM]), [], 'markdown');

    /* --- Horizontal rule widget --- */
    class HRWidget extends WidgetType {
      toDOM() { const hr = document.createElement('hr'); hr.className = 'cm-hr'; return hr; }
      ignoreEvent() { return false; }
    }

    /* --- Build decorations --- */
    function buildDecorations(view) {
      const decos = [];
      const { state } = view;
      const doc = state.doc;

      // Lines holding the cursor/selection show their raw source.
      const activeLines = new Set();
      for (const r of state.selection.ranges) {
        const a = doc.lineAt(r.from).number;
        const b = doc.lineAt(r.to).number;
        for (let i = a; i <= b; i++) activeLines.add(i);
      }
      const isActive = (pos) => activeLines.has(doc.lineAt(pos).number);

      const hide = (from, to) => {
        if (to > from) decos.push(Decoration.replace({}).range(from, to));
      };
      const mark = (from, to, cls) => {
        if (to > from) decos.push(Decoration.mark({ class: cls }).range(from, to));
      };
      const lineClass = (from, to, cls) => {
        const seen = new Set();
        let n = doc.lineAt(from).number;
        const end = doc.lineAt(to).number;
        for (; n <= end; n++) {
          if (seen.has(n)) continue;
          seen.add(n);
          const line = doc.line(n);
          decos.push(Decoration.line({ class: cls }).range(line.from));
        }
      };
      const eatSpace = (to) => (doc.sliceString(to, to + 1) === ' ' ? to + 1 : to);

      const tree = syntaxTree(state);
      tree.iterate({
        from: 0,
        to: doc.length,
        enter: (node) => {
          const name = node.name;
          const from = node.from, to = node.to;
          const active = isActive(from);

          switch (name) {
            case 'ATXHeading1': case 'ATXHeading2': case 'ATXHeading3':
            case 'ATXHeading4': case 'ATXHeading5': case 'ATXHeading6':
              mark(from, to, 'cm-heading cm-h' + name.slice(-1));
              break;
            case 'StrongEmphasis': mark(from, to, 'cm-strong'); break;
            case 'Emphasis': mark(from, to, 'cm-em'); break;
            case 'Strikethrough': mark(from, to, 'cm-strike'); break;
            case 'InlineCode': mark(from, to, 'cm-inline-code'); break;
            case 'Link': mark(from, to, 'cm-link'); break;
            case 'Blockquote': lineClass(from, to, 'cm-quote'); break;
            case 'FencedCode': case 'CodeBlock': lineClass(from, to, 'cm-codeblock'); break;

            case 'HeaderMark': if (!active) hide(from, eatSpace(to)); break;
            case 'QuoteMark':  if (!active) hide(from, eatSpace(to)); break;
            case 'EmphasisMark': if (!active) hide(from, to); break;
            case 'StrikethroughMark': if (!active) hide(from, to); break;
            case 'CodeMark':
              if (!active && node.node.parent && node.node.parent.name === 'InlineCode') hide(from, to);
              break;
            case 'LinkMark': if (!active) hide(from, to); break;
            case 'URL':
            case 'LinkTitle':
              if (!active && node.node.parent && node.node.parent.name === 'Link') hide(from, to);
              break;
            case 'HorizontalRule':
              if (!active) decos.push(Decoration.replace({ widget: new HRWidget() }).range(from, to));
              break;
          }
        },
      });

      return Decoration.set(decos, true);
    }

    const livePreview = ViewPlugin.fromClass(
      class {
        constructor(view) { this.decorations = buildDecorations(view); }
        update(u) {
          if (u.docChanged || u.selectionSet || u.viewportChanged) {
            this.decorations = buildDecorations(u.view);
          }
        }
      },
      { decorations: (v) => v.decorations }
    );

    /* --- Dark theme (Obsidian-like) --- */
    const darkTheme = EditorView.theme(
      {
        '&': { color: '#dcddde', backgroundColor: '#1e1e1e', height: '100%' },
        '.cm-scroller': {
          overflow: 'auto',
          fontFamily: '-apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif',
          lineHeight: '1.7',
        },
        '.cm-content': {
          caretColor: '#a78bfa',
          fontSize: '16px',
          padding: '24px 40px 60vh 40px',
        },
        '&.cm-focused': { outline: 'none' },
        '.cm-cursor, .cm-dropCursor': { borderLeftColor: '#a78bfa', borderLeftWidth: '2px' },
        '&.cm-focused .cm-selectionBackground, .cm-selectionBackground, .cm-content ::selection':
          { backgroundColor: '#3a3a5a' },
        '.cm-activeLine': { backgroundColor: 'rgba(255,255,255,0.025)' },
      },
      { dark: true }
    );

    /* --- Editor instance factory --- */
    function create(parent, initialDoc, onChange) {
      const state = EditorState.create({
        doc: initialDoc || '',
        extensions: [
          history(),
          drawSelection(),
          highlightActiveLine(),
          EditorView.lineWrapping,
          keymap.of([indentWithTab, ...defaultKeymap, ...historyKeymap]),
          mdLanguage.extension,
          livePreview,
          darkTheme,
          EditorView.updateListener.of((u) => {
            if (u.docChanged && typeof onChange === 'function') onChange(u.state.doc.toString());
          }),
        ],
      });
      const view = new EditorView({ state, parent });
      return {
        view,
        getValue: () => view.state.doc.toString(),
        setValue: (text) =>
          view.dispatch({ changes: { from: 0, to: view.state.doc.length, insert: text } }),
        focus: () => view.focus(),
      };
    }

    return { available: true, create };
  } catch (err) {
    console.error('CodeMirror unavailable, falling back to the plain editor:', err);
    return { available: false, error: String(err) };
  }
})();
