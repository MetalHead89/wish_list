import stylistic from '@stylistic/eslint-plugin'
import withNuxt from './.nuxt/eslint.config.mjs'

export default withNuxt(
  {
    plugins: {
      '@stylistic': stylistic
    },
    rules: {
      '@stylistic/indent': ['error', 2, { SwitchCase: 1 }],
      '@stylistic/arrow-parens': ['error', 'as-needed'],
      '@stylistic/comma-dangle': ['error', 'never'],
      '@stylistic/linebreak-style': ['error', 'unix'],
      '@stylistic/semi': ['error', 'never'],
      '@stylistic/object-curly-spacing': ['error', 'always'],
      '@stylistic/quotes': ['error', 'single'],
      '@stylistic/space-before-function-paren': ['error', {
        anonymous: 'never',
        named: 'never'
      }],
      '@stylistic/eol-last': ['error', 'always'],
      '@stylistic/max-len': ['error', {
        code: 120,
        ignoreStrings: true
      }],
      'vue/html-self-closing': ['error', {
        html: {
          normal: 'never',
          void: 'always'
        }
      }],
      'vue/multi-word-component-names': 'off',
      '@stylistic/member-delimiter-style': 'error'
    }
  }
)
