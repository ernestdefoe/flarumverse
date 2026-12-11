import Extend from 'flarum/common/extenders';
import FlarumversePage from './FlarumversePage';
import DirectoryPage from './DirectoryPage';

export default [
  // Small enough (~1 KB gz) that a lazy chunk's loader would cost more than it saves.
  new Extend.Routes().add('flarumverse', '/flarumverse', FlarumversePage).add('flarumverse.directory', '/forums', DirectoryPage),
];
