import { cva } from 'class-variance-authority'

export default {
  cvaHeader: cva([]),
  cvaFooter: cva(['bottom-sheet__footer']),
  cvaContent: cva(['bottom-sheet__content', 'relative z-[1200]', 'md:hidden', '!p-0', 'bg-cWhite']),
  cvaHeaderWrapper: cva([])
}
