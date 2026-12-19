import Extend from 'flarum/common/extenders';
import MastheadPortal from './components/Portal';

/*
 * The portal's route, registered before the app mounts: core decides which
 * route `/` belongs to from `default_route` during mount, so the portal has
 * to exist by then for "the portal is the home page" to work.
 */
export default [new Extend.Routes().add('masthead.portal', '/portal', MastheadPortal)];
