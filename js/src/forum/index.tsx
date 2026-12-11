import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import IndexSidebar from 'flarum/forum/components/IndexSidebar';
import LinkButton from 'flarum/common/components/LinkButton';
import type ItemList from 'flarum/common/utils/ItemList';
import type Mithril from 'mithril';

export { default as extend } from './extend';

const t = (key: string) => app.translator.trans('ernestdefoe-flarumverse.forum.' + key);

app.initializers.add('ernestdefoe/flarumverse', () => {
  // Shown once the forum has a partner; the number rides on the forum payload.
  extend(IndexSidebar.prototype, 'navItems', function (items: ItemList<Mithril.Children>) {
    if (app.forum.attribute('flarumverseDirectory')) {
      items.add(
        'flarumverseDirectory',
        <LinkButton href={app.route('flarumverse.directory')} icon="fas fa-compass">
          {t('directory.nav')}
        </LinkButton>,
        79
      );
    }
    if ((app.forum.attribute<number>('flarumversePartners') || 0) < 1) return;

    items.add(
      'flarumverse',
      <LinkButton href={app.route('flarumverse')} icon="fas fa-circle-nodes">
        {t('nav')}
      </LinkButton>,
      80
    );
  });
});
