import app from 'flarum/forum/app';
import header from './header';
import topic from './topic';
import registerWidgets from './widgets';
import tagsPage from './tagsPage';

export { default as MastheadPortal } from './components/Portal';
export { default as WidgetSlot } from './components/WidgetSlot';
export { default as extend } from './extend';

app.initializers.add(
  'ernestdefoe-masthead',
  () => {
    header();
    topic();
    registerWidgets();
    tagsPage();
  },
  // Last, so the header split runs after every extension has added its
  // controls — an item added after the split would land on the wrong row.
  -100
);
