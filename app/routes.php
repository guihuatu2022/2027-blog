<?php
/**
 * 路由表
 * v1.0：全部功能已接入数据库
 *
 * @var Router $router
 */

// ---------- 前台（网址见 core/Url.php：/?s=posts、/?p=12 …）----------
$router->get('/', function () { PostController::home(); }, 'home');
$router->get('/sy-rewrite-test', function () { header('Content-Type: text/plain'); echo 'sy-rewrite-ok'; });
$router->get('/favicon.svg', function () { SeoController::favicon(); }, 'favicon');
$router->get('/robots.txt', function () { SeoController::robots(); }, 'robots');
$router->get('/sitemap.xml', function () { SeoController::sitemap(); }, 'sitemap');
$router->get('/posts', function () { PostController::index(); }, 'posts');
$router->get('/posts/{slug}', function ($p) { PostController::index($p); }, 'posts.cat');
$router->get('/post/{slug}', function ($p) { PostController::show($p); }, 'post');
$router->post('/post/{id}/unlock', function ($p) { PostController::unlock($p); }, 'post.unlock');
$router->get('/archive', function () { PostController::archive(); }, 'archive');
$router->get('/albums', function () { AlbumController::index(); }, 'albums');
$router->get('/albums/{slug}', function ($p) { AlbumController::index($p); }, 'albums.cat');
$router->get('/album/{slug}', function ($p) { AlbumController::show($p); }, 'album');
$router->post('/album/{id}/unlock', function ($p) { AlbumController::unlock($p); }, 'album.unlock');
$router->get('/drive', function () { DriveController::index(); }, 'drive');
$router->get('/drive/{id}', function ($p) { DriveController::show($p); }, 'drive-file');
$router->get('/drive/{slug}', function ($p) { DriveController::index($p); }, 'drive.cat');
$router->get('/drive/{id}/download', function ($p) { DriveController::download($p); }, 'drive.download');
$router->get('/drive/{id}/lyrics', function ($p) { DriveController::lyrics($p); }, 'drive.lyrics');
$router->get('/drive/{id}/preview', function ($p) { DriveController::previewData($p); }, 'drive.preview');
$router->get('/media/photo/{id}', function ($p) { AlbumController::photo($p); }, 'media.photo');
$router->get('/media/attachment/{id}', function ($p) { AttachmentController::serve($p); }, 'media.attachment');
$router->get('/guestbook', function () { GuestbookController::index(); }, 'guestbook');
$router->post('/api/comment', function () { CommentController::submit(); }, 'api.comment');
$router->get('/nav', function () { NavController::index(); }, 'nav');
$router->get('/todo', function () { TodoController::index(); }, 'todo');
$router->get('/cron/backup', function () { BackupController::cron(); }, 'cron.backup');
// 旧版（1.0.4 及以前）网址兼容，打开后自动跳到新网址
$router->get('/category/{slug}', function ($p) { PostController::index($p); });
$router->get('/archives/{slug}', function ($p) { PostController::show($p); });

// ---------- 登录接口 ----------
$router->post('/api/login', function () { AuthController::login(); }, 'api.login');
$router->post('/api/logout', function () { AuthController::logout(); }, 'api.logout');

// ---------- 后台页面 ----------
$router->get('/admin', function () { DashboardController::index(); }, 'admin/dashboard');
$router->get('/admin/posts', function () { AdminPostController::index(); }, 'admin/posts');
$router->get('/admin/post-edit', function () { AdminPostController::edit(); }, 'admin/post-edit');
$router->get('/admin/albums', function () { AdminAlbumController::index(); }, 'admin/albums');
$router->get('/admin/drive', function () { AdminDriveController::index(); }, 'admin/drive');
$router->get('/admin/comments', function () { CommentController::admin(); }, 'admin/comments');
$router->get('/admin/nav', function () { NavController::admin(); }, 'admin/nav');
$router->get('/admin/backup/{id}/download', function ($p) { BackupController::download($p); }, 'backup.download');
$router->get('/admin/settings', function () { SettingsController::page(); }, 'admin/settings');

// ---------- 后台接口 ----------
$router->post('/api/admin/post/save', function () { AdminPostController::save(); }, 'api.post.save');
$router->post('/api/admin/post/preview', function () { AdminPostController::preview(); }, 'api.post.preview');
$router->post('/api/admin/post/media', function () { AdminPostController::mediaOptions(); }, 'api.post.media');
$router->post('/api/admin/ai/assist', function () { AdminPostController::aiAssist(); }, 'api.ai.assist');
$router->post('/api/admin/post/delete', function () { AdminPostController::delete(); }, 'api.post.delete');
$router->post('/api/admin/post/pin', function () { AdminPostController::pin(); }, 'api.post.pin');
$router->post('/api/admin/post/move', function () { AdminPostController::move(); }, 'api.post.move');
$router->post('/api/admin/post-cat/save', function () { AdminPostController::catSave(); }, 'api.postcat.save');
$router->post('/api/admin/post-cat/delete', function () { AdminPostController::catDelete(); }, 'api.postcat.delete');
$router->post('/api/admin/settings/save', function () { SettingsController::save(); }, 'api.settings.save');
$router->post('/api/admin/settings/password', function () { SettingsController::password(); }, 'api.settings.password');
$router->post('/api/admin/ai/test', function () { SettingsController::aiTest(); }, 'api.ai.test');
$router->post('/api/admin/ai/models', function () { SettingsController::aiModels(); }, 'api.ai.models');
$router->post('/api/admin/comment/reply', function () { CommentController::reply(); }, 'api.comment.reply');
$router->post('/api/admin/comment/batch', function () { CommentController::batch(); }, 'api.comment.batch');
$router->post('/api/admin/comment/block', function () { CommentController::block(); }, 'api.comment.block');
$router->post('/api/admin/comment/settings', function () { CommentController::settings(); }, 'api.comment.settings');
$router->post('/api/admin/storage/save', function () { StorageController::save(); }, 'api.storage.save');
$router->post('/api/admin/storage/test', function () { StorageController::test(); }, 'api.storage.test');
$router->post('/api/admin/storage/toggle', function () { StorageController::toggle(); }, 'api.storage.toggle');
$router->post('/api/admin/storage/delete', function () { StorageController::delete(); }, 'api.storage.delete');
$router->post('/api/admin/storage/bind', function () { StorageController::bind(); }, 'api.storage.bind');
$router->post('/api/admin/storage/browse', function () { StorageController::browse(); }, 'api.storage.browse');
$router->post('/api/admin/storage/mkdir', function () { StorageController::mkdir(); }, 'api.storage.mkdir');
$router->post('/api/admin/album-cat/save', function () { AdminAlbumController::catSave(); }, 'api.albumcat.save');
$router->post('/api/admin/album-cat/delete', function () { AdminAlbumController::catDelete(); }, 'api.albumcat.delete');
$router->post('/api/admin/album/save', function () { AdminAlbumController::save(); }, 'api.album.save');
$router->post('/api/admin/album/delete', function () { AdminAlbumController::delete(); }, 'api.album.delete');
$router->post('/api/admin/photo/upload', function () { AdminAlbumController::upload(); }, 'api.photo.upload');
$router->post('/api/admin/photo/save', function () { AdminAlbumController::photoSave(); }, 'api.photo.save');
$router->post('/api/admin/photo/toggle-hidden', function () { AdminAlbumController::photoToggleHidden(); }, 'api.photo.togglehidden');
$router->post('/api/admin/photo/delete', function () { AdminAlbumController::photoDelete(); }, 'api.photo.delete');
$router->post('/api/admin/photo/move', function () { AdminAlbumController::photoMove(); }, 'api.photo.move');
$router->post('/api/admin/photo/cover', function () { AdminAlbumController::setCover(); }, 'api.photo.cover');
$router->post('/api/admin/photo/sort', function () { AdminAlbumController::photoSort(); }, 'api.photo.sort');
$router->post('/api/admin/drive-cat/save', function () { AdminDriveController::catSave(); }, 'api.drivecat.save');
$router->post('/api/admin/drive-cat/delete', function () { AdminDriveController::catDelete(); }, 'api.drivecat.delete');
$router->post('/api/admin/drive/upload', function () { AdminDriveController::upload(); }, 'api.drive.upload');
$router->post('/api/admin/drive/mp-init', function () { AdminDriveController::multipartInit(); }, 'api.drive.mpinit');
$router->post('/api/admin/drive/mp-done', function () { AdminDriveController::multipartDone(); }, 'api.drive.mpdone');
$router->post('/api/admin/drive/mp-abort', function () { AdminDriveController::multipartAbort(); }, 'api.drive.mpabort');
$router->post('/api/admin/drive/file-save', function () { AdminDriveController::fileSave(); }, 'api.drive.filesave');
$router->post('/api/admin/drive/file-toggle-hidden', function () { AdminDriveController::fileToggleHidden(); }, 'api.drive.filetogglehidden');
$router->post('/api/admin/drive/file-delete', function () { AdminDriveController::fileDelete(); }, 'api.drive.filedelete');
$router->post('/api/admin/drive/file-move', function () { AdminDriveController::fileMove(); }, 'api.drive.filemove');
$router->post('/api/admin/attachment/list', function () { AttachmentController::list(); }, 'api.attach.list');
$router->post('/api/admin/attachment/upload', function () { AttachmentController::upload(); }, 'api.attach.upload');
$router->post('/api/admin/attachment/delete', function () { AttachmentController::delete(); }, 'api.attach.delete');
$router->post('/api/admin/nav-cat/save', function () { NavController::catSave(); }, 'api.navcat.save');
$router->post('/api/admin/nav-cat/delete', function () { NavController::catDelete(); }, 'api.navcat.delete');
$router->post('/api/admin/nav/save', function () { NavController::siteSave(); }, 'api.nav.save');
$router->post('/api/admin/nav/delete', function () { NavController::siteDelete(); }, 'api.nav.delete');
$router->post('/api/admin/nav/move', function () { NavController::siteMove(); }, 'api.nav.move');
$router->post('/api/admin/nav/sort', function () { NavController::siteSort(); }, 'api.nav.sort');
$router->post('/api/admin/todo/save', function () { TodoController::save(); }, 'api.todo.save');
$router->post('/api/admin/todo/delete', function () { TodoController::delete(); }, 'api.todo.delete');
$router->post('/api/admin/todo/restore', function () { TodoController::restore(); }, 'api.todo.restore');
$router->post('/api/admin/todo/sort', function () { TodoController::sort(); }, 'api.todo.sort');
$router->post('/api/admin/todo/report', function () { TodoController::report(); }, 'api.todo.report');
$router->post('/api/admin/todo/export', function () { TodoController::export(); }, 'api.todo.export');
$router->post('/api/admin/backup/settings', function () { BackupController::settings(); }, 'api.backup.settings');
$router->post('/api/admin/backup/run', function () { BackupController::runNow(); }, 'api.backup.run');
$router->post('/api/admin/backup/restore', function () { BackupController::restore(); }, 'api.backup.restore');
$router->post('/api/admin/backup/delete', function () { BackupController::delete(); }, 'api.backup.delete');
$router->post('/api/admin/backup/export-md', function () { BackupController::exportMarkdown(); }, 'api.backup.exportmd');
$router->post('/api/admin/mail/test', function () { CommentController::mailTest(); }, 'api.mail.test');
$router->post('/api/admin/album/cover-options', function () { AdminAlbumController::coverOptions(); }, 'api.album.coveroptions');
$router->post('/api/admin/album/import-photo', function () { AdminAlbumController::importPhoto(); }, 'api.album.importphoto');
$router->post('/api/admin/drive/import-files', function () { AdminDriveController::importFiles(); }, 'api.drive.importfiles');
$router->post('/api/admin/drive/import-dir', function () { AdminDriveController::importDir(); }, 'api.drive.importdir');
