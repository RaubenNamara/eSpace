// Small labels are written with a fixed size (text-[11px]), which would stay small when a person
// chooses larger text (stores/reading.ts). Each is multiplied by --text-scale, 1 unless they did.
const scaleFixedText = () => ({
  postcssPlugin: 'scale-fixed-text',
  OnceExit(root) {
    root.walkDecls('font-size', d => {
      if (/^[\d.]+px$/.test(d.value) && /\.(?:[\w-]+\\:)*text-\\\[/.test(d.parent.selector || '')) d.value = `calc(${d.value} * var(--text-scale, 1))`
    })
  }
})
scaleFixedText.postcss = true

export default {
  plugins: [(await import('tailwindcss')).default, scaleFixedText, (await import('autoprefixer')).default],
}
