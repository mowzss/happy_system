SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

/*!40101 SET @OLD_CHARACTER_SET_CLIENT = @@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS = @@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION = @@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;


CREATE TABLE `ha_system_attachment`
(
    `id`          int(11) UNSIGNED      NOT NULL,
    `uid`         mediumint(8) UNSIGNED NOT NULL DEFAULT '0' COMMENT '用户id',
    `name`        varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '文件名',
    `path`        varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '文件路径',
    `url`         varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '文件链接',
    `imagewidth`  int(10) UNSIGNED               DEFAULT '0' COMMENT '宽度',
    `imageheight` int(10) UNSIGNED               DEFAULT '0' COMMENT '高度',
    `mime`        varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '文件mime类型',
    `ext`         varchar(16) COLLATE utf8mb4_unicode_ci  NOT NULL DEFAULT '' COMMENT '文件类型',
    `size`        int(11) UNSIGNED      NOT NULL DEFAULT '0' COMMENT '文件大小',
    `md5`         varchar(32) COLLATE utf8mb4_unicode_ci  NOT NULL DEFAULT '' COMMENT '文件md5',
    `sha1`        varchar(40) COLLATE utf8mb4_unicode_ci  NOT NULL DEFAULT '' COMMENT 'sha1 散列值',
    `driver`      varchar(16) COLLATE utf8mb4_unicode_ci  NOT NULL DEFAULT 'local' COMMENT '上传驱动',
    `create_time` int(10) UNSIGNED               DEFAULT NULL COMMENT '上传时间',
    `update_time` int(10) UNSIGNED               DEFAULT NULL COMMENT '更新时间'
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4
  COLLATE = utf8mb4_unicode_ci COMMENT ='附件表';

CREATE TABLE `ha_system_config`
(
    `id`          int(11) NOT NULL,
    `name`        varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '配置名称',
    `type`        varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '配置类型',
    `title`       varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '配置说明',
    `group_id`    int(11)                                NOT NULL DEFAULT '0' COMMENT '配置分组',
    `options`     text COLLATE utf8mb4_unicode_ci COMMENT '配置项',
    `help`        text COLLATE utf8mb4_unicode_ci COMMENT '配置说明',
    `value`       longtext COLLATE utf8mb4_unicode_ci COMMENT '配置值',
    `extend`      text COLLATE utf8mb4_unicode_ci COMMENT '扩展属性',
    `list`        int(11)                                NOT NULL DEFAULT '0' COMMENT '排序',
    `module`      varchar(64) COLLATE utf8mb4_unicode_ci          DEFAULT NULL COMMENT '归属模块',
    `status`      tinyint(2)                             NOT NULL DEFAULT '1' COMMENT '状态',
    `create_time` int(11)                                         DEFAULT '0' COMMENT '创建时间',
    `update_time` int(11) DEFAULT '0' COMMENT '更新时间'
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4
  COLLATE = utf8mb4_unicode_ci COMMENT ='网站配置';

INSERT INTO `ha_system_config`
VALUES (1, 'storage_driver', 'radio', '存储引擎', 4,
        'local|本地\noss|阿里云oss|oss_accesskeyid,oss_accesskeysecret,oss_bucket,oss_domain,oss_endpoint\nqiniu|七牛云|qiniu_domain,qiniu_secret,qiniu_access,qiniu_bucket',
        '', 'local', NULL, 0, 'system', 1, 1733713725, 1736439933);
INSERT INTO `ha_system_config`
VALUES (2, 'site_name', 'text', '网站名称', 1, '', '', '优选目录', NULL, 20, 'system', 1, 1733733724, 1795919698);
INSERT INTO `ha_system_config`
VALUES (3, 'seo_title', 'text', '网站标题', 1, '', '', '网站标题', NULL, 19, 'system', 1, 1733733742, 1733733752);
INSERT INTO `ha_system_config`
VALUES (4, 'seo_keywords', 'text', '网站关键词', 1, '', '', '网站关键词', NULL, 17, 'system', 1, 1733733850,
        1733733901);
INSERT INTO `ha_system_config`
VALUES (5, 'seo_description', 'textarea', '网站描述', 1, '', '', '网站描述', NULL, 16, 'system', 1, 1733733889,
        1733733901);
INSERT INTO `ha_system_config`
VALUES (6, 'file_type', 'text', '上传文件类型', 4, '', '多个,号分割', 'gif,ico,jpg,png,jpeg,svg,pdf', NULL, 0, 'system',
        1, 1733733995, 1734016919);
INSERT INTO `ha_system_config`
VALUES (7, 'oss_endpoint', 'text', 'endpoint', 4, '', '', '', NULL, 0, 'system', 1, 1733750382, 1734448128);
INSERT INTO `ha_system_config`
VALUES (8, 'oss_domain', 'text', '域名', 4, '', '', '', NULL, 0, 'system', 1, 1733750422, 1734448128);
INSERT INTO `ha_system_config`
VALUES (9, 'oss_bucket', 'text', 'bucket', 4, '', '', '', NULL, 0, 'system', 1, 1733750444, 1734448128);
INSERT INTO `ha_system_config`
VALUES (10, 'oss_accesskeysecret', 'text', 'keysecret', 4, '', '', '', NULL, 0, 'system', 1, 1733750477, 1734448128);
INSERT INTO `ha_system_config`
VALUES (11, 'oss_accesskeyid', 'text', 'keyid', 4, '', '', '', NULL, 0, 'system', 1, 1733750500, 1736439944);
INSERT INTO `ha_system_config`
VALUES (12, 'file_size', 'text', '文件大小限制', 4, '',
        '最大上传大小，单位b，默认102400， 10Mb按需设置 一般最大不建议超过50Mb', '50', NULL, 0, 'system', 1, 1733801716,
        1733991578);
INSERT INTO `ha_system_config`
VALUES (13, 'site_logo', 'image', '网站LOGO', 1, '', '', '', NULL, 15, 'system', 1, 1733801969, 1734621924);
INSERT INTO `ha_system_config`
VALUES (14, 'qiniu_bucket', 'text', 'bucket', 4, '', '', '', NULL, 0, 'system', 1, 1734454078, 1734454703);
INSERT INTO `ha_system_config`
VALUES (15, 'qiniu_access', 'text', 'accessKey ', 4, '', '', '', NULL, 0, 'system', 1, 1734454126, 1734454703);
INSERT INTO `ha_system_config`
VALUES (16, 'qiniu_secret', 'text', 'secretKey ', 4, '', '', '', NULL, 0, 'system', 1, 1734454157, 1734454703);
INSERT INTO `ha_system_config`
VALUES (17, 'qiniu_domain', 'text', '访问域名', 4, '', '', '', NULL, 0, 'system', 1, 1734454447, 1734454703);
INSERT INTO `ha_system_config`
VALUES (18, 'copyright', 'textarea', '版权信息', 1, '', '', 'hpAdmin', NULL, 14, 'system', 1, 1734602379, 1736139452);
INSERT INTO `ha_system_config`
VALUES (19, 'mail_host', 'text', '邮件服务器', 3, '', '', 'smtp.qq.com', NULL, 100, 'system', 1, 1735801122,
        1735802269);
INSERT INTO `ha_system_config`
VALUES (20, 'mail_username', 'text', '邮箱账号', 3, '', '', '', NULL, 91, 'system', 1, 1735801302, 1735802304);
INSERT INTO `ha_system_config`
VALUES (21, 'mail_password', 'text', '邮箱密码', 3, '', '', '', NULL, 90, 'system', 1, 1735801367, 1735802304);
INSERT INTO `ha_system_config`
VALUES (22, 'mail_port', 'text', '端口', 3, '', '', '465', NULL, 99, 'system', 1, 1735801925, 1735802269);
INSERT INTO `ha_system_config`
VALUES (23, 'mail_test', 'switchs', '发送测试邮件', 3, '0|不发送\n1|发送', '', '1', NULL, 10, 'system', 1, 1735802080,
        1735804998);
INSERT INTO `ha_system_config`
VALUES (24, 'mail_send_user', 'text', '测试收件邮箱', 3, '', '', '', NULL, 5, 'system', 1, 1735802132, 1735804998);
INSERT INTO `ha_system_config`
VALUES (25, 'is_open_site', 'switchs', '网站是否开启', 1, '1|开启\n0|关闭', '是否开启站点', '1', NULL, 13, 'system', 1,
        1735962684, 1735974616);
INSERT INTO `ha_system_config`
VALUES (26, 'icp_number', 'text', 'ICP备案号', 1, '', '', 'XICP备XXXXX号', NULL, 12, 'system', 1, 1736139836,
        1736139873);
INSERT INTO `ha_system_config`
VALUES (27, 'wa_number', 'text', '网安备案号', 1, '', '', '', NULL, 11, 'system', 1, 1736213129, 1736213129);
INSERT INTO `ha_system_config`
VALUES (28, 'sms_access_key_id', 'text', '阿里 AccessKey ID', 5, '', '号码认证服务（Dypnsapi）的 AccessKey ID', '', NULL,
        0, 'system', 1, 1736217060,
        1736217060);
INSERT INTO `ha_system_config`
VALUES (29, 'sms_access_key_secret', 'text', '阿里 AccessKey Secret', 5, '',
        '号码认证服务（Dypnsapi）的 AccessKey Secret', '', NULL, 0, 'system', 1, 1736217106,
        1736217106);
INSERT INTO `ha_system_config`
VALUES (30, 'sms_sign_name', 'text', '短信签名', 5, '', '使用号码认证控制台赠送的签名名称，暂不支持自定义签名', '', NULL,
        0, 'system', 1, 1736217146, 1736217153);
INSERT INTO `ha_system_config`
VALUES (31, 'sms_code_template', 'text', '短信模板 CODE', 5, '',
        '使用号码认证控制台赠送的模板 CODE；模板变量须为 code、min，验证码由 ##code## 占位符交由阿里云生成，min 为有效分钟数', '', NULL, 0,
        'system', 1,
        1736217219, 1736217219);
INSERT INTO `ha_system_config`
VALUES (32, 'is_reg', 'switchs', '开启注册', 2, '1|开启\n0|关闭', '', '0', NULL, 0, 'system', 1, 1736217376,
        1736217951);
INSERT INTO `ha_system_config`
VALUES (33, 'is_reg_image_code', 'select', '注册图形验证码', 2, '0|关闭\n1|开启\n2|自动（3次失败后开启）', '', '0', NULL,
        0, 'system', 1, 1736217499, 1736217951);
INSERT INTO `ha_system_config`
VALUES (34, 'is_reg_sms_code', 'switchs', '注册短信验证码', 2, '0|关闭\n1|开启', '', '0', NULL, 0, 'system', 1,
        1736217584, 1736217951);
INSERT INTO `ha_system_config`
VALUES (35, 'is_login_image_code', 'select', '登录图形验证码', 2, '0|关闭\n1|开启\n2|自动（三次失败自动开启）', '', '0',
        NULL, 0, 'system', 1, 1736217669, 1736217951);
INSERT INTO `ha_system_config`
VALUES (36, 'forbid_username', 'textarea', '禁止注册账号', 2, '', '每行一个', 'admin', NULL, 0, 'system', 1, 1736217885,
        1736217966);
INSERT INTO `ha_system_config`
VALUES (37, 'square_logo', 'image', '方形LOGO', 1, '', '后台，二维码等场景使用', '', NULL, 10, 'system', 1, 1736227701,
        1736439835);
INSERT INTO `ha_system_config`
VALUES (38, 'home_pc_style', 'select', '网站PC风格', 1,
        '\\happy\\admin\\libs\\helper\\TemplateHelper@getTemplateData@home', '', 'default', NULL, 9, 'system', 1,
        1736259709, 1736262456);
INSERT INTO `ha_system_config`
VALUES (39, 'home_wap_style', 'select', '网站wap风格', 1,
        '\\happy\\admin\\libs\\helper\\TemplateHelper@getTemplateData@home', '', 'default', NULL, 8, 'system', 1,
        1736259735, 1736261908);
INSERT INTO `ha_system_config`
VALUES (40, 'admin_style', 'select', '后台风格', 1,
        '\\happy\\admin\\libs\\helper\\TemplateHelper@getTemplateData@admin', '', 'default', NULL, 7, 'system', 1,
        1736259762, 1736261908);
INSERT INTO `ha_system_config`
VALUES (41, 'user_pc_style', 'select', '会员PC风格', 1,
        '\\happy\\admin\\libs\\helper\\TemplateHelper@getTemplateData@user', '', 'default', NULL, 6, 'system', 1,
        1736259818, 1736264408);
INSERT INTO `ha_system_config`
VALUES (42, 'user_wap_style', 'select', '会员wap风格', 1,
        '\\happy\\admin\\libs\\helper\\TemplateHelper@getTemplateData@user', '', 'default', NULL, 5, 'system', 1,
        1736259844, 1736264408);
INSERT INTO `ha_system_config`
VALUES (43, 'site_domain', 'text', '网站域名', 1, '',
        '尽量填写域名，需要带http://或https:// 命令行等模式下部分服务需使用域名', '', NULL, 4, 'system', 1, 1776861707,
        1776861707);
INSERT INTO `ha_system_config`
VALUES (44, 'is_open', 'switchs', '开启推送', 6, '1|开启\n0|关闭', '是否开启IndexNow推送', '', NULL, 1000,
        'p_index_now', 1, 1776861707, 1776861707);
INSERT INTO `ha_system_config`
VALUES (45, 'open_module', 'checkbox', '开启模块', 6, '\\app\\common\\fun\\system\\SystemModule@getAllModule',
        '选择开启IndexNow推送模块', '', NULL, 800, 'p_index_now', 1, 1776861707, 1776861707);
INSERT INTO `ha_system_config`
VALUES (46, 'index_key', 'text', '推送秘钥', 6, '', '设置推送秘钥', '5c24c0585ea94a21258dd3d95b05ca51', NULL, 900,
        'p_index_now', 1, 1776861707, 1776861707);
INSERT INTO `ha_system_config`
VALUES (47, 'editor_default', 'select', '默认富文本编辑器', 1,
        'tinymce|tinymce编辑器\nwangeditor|WangEditor\nueditor|百度Ueditor',
        '模型设计中默认的富文本编辑器，如模型设计中指定了编辑器，则此设置无效', '', NULL, 3, 'system', 1, 1776861707,
        1776861707);
INSERT INTO `ha_system_config`
VALUES (48, 'static_upload', 'radio', '前端静态文件存储位置', 7, 'local|本地\noss|阿里云oss\nqiniu|七牛云',
        '前端静态文件存储位置，如存储至阿里云oss则需要在系统设置-存储配置中配置oss信息。 配置后可执行php think cloud:upload-static 初始化上传静态文件数据,也可以通过定时任务执行。',
        'local', NULL, 0, 'system', 1, 1776861707, 1776861707);
INSERT INTO `ha_system_config`
VALUES (49, 'static_prefix', 'text', '云存储路径前缀', 7, '', '上传至远程的文件路径前缀', 'static', NULL, 0, 'system',
        1, 1776861707, 1776861707);
INSERT INTO `ha_system_config`
VALUES (50, 'static_local_path', 'text', '本地文件路径', 7, '', '静态文件本地位置 无需public', 'static', NULL, 0,
        'system', 1, 1776861707, 1776861707);
INSERT INTO `ha_system_config`
VALUES (51, 'static_version', 'text', '前端资源版本号', 7, '', '适应前端资源缓存，默认上传云存储资源后自动设置版本号',
        '26.1129.354810', NULL, 0, 'system', 1, 1776861707, 1776861707);
INSERT INTO `ha_system_config`
VALUES (52, 'posters_image', 'image', '默认海报图片', 1, '',
        '系统全局默认海报图片，海报生成时候如果没有设置图片则使用此图片，优先级低于模块默认海报图片', '', NULL, 2,
        'system', 1, 1776861707, 1776861707);
INSERT INTO `ha_system_config`
VALUES (53, 'site_wap_domain', 'text', '手机版域名', 8, '', '填写域名，需要包含http://或https:// 无需/结尾', '', NULL, 0,
        'system', 1, 1776861707, 1776861707);
INSERT INTO `ha_system_config`
VALUES (54, 'is_wap_domain', 'switchs', '是否使用手机版域名', 8, '0|否\n1|是', '是否使用手机版独立域名访问', '0', NULL,
        0, 'system', 1, 1776861707, 1776861707);
INSERT INTO `ha_system_config`
VALUES (55, 'is_wap_domain_dump', 'switchs', '手机版域名是否重定向', 8, '0|否\n1|是',
        '开启重定向后，pc端访问手机版域名时，将自动重定向到pc端域名', '0', NULL, 0, 'system', 1, 1776861707, 1776861707);
INSERT INTO `ha_system_config`
VALUES (56, 'is_wap_dump_type', 'switchs', '重定向方式', 8, '1|php\n0|JavaScript',
        '开启重定向后 重定向方案 js需自行在前端实现', '0', NULL, 0, 'system', 1, 1776861707, 1776861707);
INSERT INTO `ha_system_config`
VALUES (57, 'baidu_push_wap_domain', 'text', '百度 PUSH 移动端域名', 9, '',
        '移动端推送域名，需包含http://或https:// 无需/结尾；必须与百度站长平台中已验证的移动端站点一致', '', NULL, 0,
        'system', 1, 1776861707, 1776861707);
INSERT INTO `ha_system_config`
VALUES (58, 'no_password_publish', 'text', '免密发布Token', 9, '',
        '免密发布接口（各模块 publish）校验用的令牌，采集端通过 token 参数或 publish_token 请求头传入；留空表示不开启免密发布',
        '', NULL, 0, 'system', 1, 1795255575, 1795255575);
INSERT INTO `ha_system_config`
VALUES (59, 'feedback_notify_emails', 'text', '反馈通知目标邮箱', 10, '',
        '收到新的举报反馈时发送给这些邮箱，多个用英文逗号分隔；留空则不发送通知。', '', '', 100, 'system', 1, 1795919698,
        1795919698);
INSERT INTO `ha_system_config`
VALUES (60, 'site_logo_image', 'image', 'OpenGraph默认图片', 1, '',
        '社交分享（微信/QQ/微博等）抓取页面时展示的默认图片，用于 og:image 与 twitter:image。留空则回退使用「方形LOGO」。建议尺寸 1200×630。',
        '', '', 1, 'system', 1, 1795919698, 1795919698);
INSERT INTO `ha_system_config`
VALUES (61, 'site_subtitle', 'text', '网站副标题', 1, '', '显示在网站顶部信息条等位置的副标题。', '', '', 18, 'system',
        1, 1795919698, 1795919698);
-- Api设置（group 9）：统计/推送相关密钥与域名，供前端统计代码与百度推送使用
INSERT INTO `ha_system_config`
VALUES (62, 'baidu_tag_api', 'text', '百度 ApiId Key', 9, '', '', '', '', 0, 'system', 1, 1795919698, 1795919698);
INSERT INTO `ha_system_config`
VALUES (63, 'baidu_tag_secret', 'text', '百度 Secret Key', 9, '', '', '', '', 0, 'system', 1, 1795919698, 1795919698);
INSERT INTO `ha_system_config`
VALUES (64, 'baidu_tongji', 'text', '百度统计', 9, '', '', '', '', 0, 'system', 1, 1795919698, 1795919698);
INSERT INTO `ha_system_config`
VALUES (65, 'toutiao_push', 'text', '头条PUSH', 9, '', '', '', '', 0, 'system', 1, 1795919698, 1795919698);
INSERT INTO `ha_system_config`
VALUES (66, 'clarity', 'text', '必应clarity', 9, '', '', '', '', 0, 'system', 1, 1795919698, 1795919698);
INSERT INTO `ha_system_config`
VALUES (67, '51_tongji', 'text', '51统计', 9, '', '', '', '', 0, 'system', 1, 1795919698, 1795919698);
INSERT INTO `ha_system_config`
VALUES (68, '51_lingque', 'text', '51灵雀', 9, '', '', '', '', 0, 'system', 1, 1795919698, 1795919698);
INSERT INTO `ha_system_config`
VALUES (69, 'baidu_push_domain', 'text', '百度 PUSH 域名', 9, '', '推送域名，需包含http://或https:// 无需/结尾；必须与百度站长平台中已验证的站点一致', '', '', 0, 'system', 1, 1795919698, 1795919698);
INSERT INTO `ha_system_config`
VALUES (70, 'baidu_push_token', 'text', '百度 PUSH Token', 9, '', '百度站长平台推送令牌', '', '', 0, 'system', 1, 1795919698, 1795919698);
INSERT INTO `ha_system_config`
VALUES (71, 'sms_scheme_name', 'text', '认证方案名称', 5, '',
        '留空使用默认方案；若控制台创建了方案，发送与核验必须填写同一个方案名称', '', '', 0, 'system', 1, 1797568800,
        1797568800);
INSERT INTO `ha_system_config`
VALUES (72, 'sms_region_id', 'text', 'RegionId', 5, '', '阿里云地域 ID，默认 cn-hangzhou', 'cn-hangzhou', '', 0,
        'system', 1, 1797568800, 1797568800);
INSERT INTO `ha_system_config`
VALUES (73, 'sms_endpoint', 'text', 'Endpoint', 5, '', '号码认证服务接入点，默认 dypnsapi.aliyuncs.com',
        'dypnsapi.aliyuncs.com', '', 0, 'system', 1, 1797568800, 1797568800);
INSERT INTO `ha_system_config`
VALUES (74, 'oauth_qq_appid', 'text', 'QQ AppID', 11, '', 'QQ 互联应用的 AppID，留空则不展示 QQ 登录入口', '', '',
        0, 'system', 1, 1797568800, 1797568800);
INSERT INTO `ha_system_config`
VALUES (75, 'oauth_qq_appkey', 'text', 'QQ AppKey', 11, '', 'QQ 互联应用的 AppKey', '', '', 0, 'system', 1,
        1797568800, 1797568800);
INSERT INTO `ha_system_config`
VALUES (76, 'oauth_qq_redirect_uri', 'text', 'QQ 回调地址', 11, '',
        '需与 QQ 互联后台登记的回调地址完全一致；留空则自动使用「网站域名 + /oauth/qq.html」', '', '', 0, 'system',
        1, 1797568800, 1797568800);
INSERT INTO `ha_system_config`
VALUES (77, 'oauth_wxxcx_appid', 'text', '微信小程序 AppID', 11, '', '微信小程序 AppID，用于小程序 code 换取 openid',
        '', '', 0, 'system', 1, 1797568800, 1797568800);
INSERT INTO `ha_system_config`
VALUES (78, 'oauth_wxxcx_appsecret', 'text', '微信小程序 AppSecret', 11, '', '微信小程序 AppSecret，请勿对外泄露', '',
        '', 0, 'system', 1, 1797568800, 1797568800);

CREATE TABLE `ha_system_config_group`
(
    `id`     int(11) NOT NULL,
    `title`    varchar(256) DEFAULT NULL COMMENT '名称',
    `sys_show` int(11)      DEFAULT '0' COMMENT '系统设置显示',
    `module`   varchar(255) DEFAULT '' COMMENT '归属模块 system为系统模块',
    `status` int(11) DEFAULT '1' COMMENT '状态'
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4 COMMENT ='设置分组';

INSERT INTO `ha_system_config_group`
VALUES (1, '基础设置', 1, 'system', 1);
INSERT INTO `ha_system_config_group`
VALUES (2, '会员设置', 1, 'system', 1);
INSERT INTO `ha_system_config_group`
VALUES (3, '邮件设置', 1, 'system', 1);
INSERT INTO `ha_system_config_group`
VALUES (4, '存储设置', 1, 'system', 1);
INSERT INTO `ha_system_config_group`
VALUES (5, '短信设置', 1, 'system', 1);
INSERT INTO `ha_system_config_group`
VALUES (6, 'IndexNow推送', 0, 'p_index_now', 1);
INSERT INTO `ha_system_config_group`
VALUES (7, '前端资源', 1, 'system', 1);
INSERT INTO `ha_system_config_group`
VALUES (8, '手机版设置', 1, 'system', 1);
INSERT INTO `ha_system_config_group`
VALUES (9, 'Api设置', 1, 'system', 1);
INSERT INTO `ha_system_config_group`
VALUES (10, '通知管理', 1, 'system', 1);
INSERT INTO `ha_system_config_group`
VALUES (11, '第三方登录', 1, 'system', 1);

CREATE TABLE `ha_system_event`
(
    `id`          int(11) UNSIGNED NOT NULL,
    `name`        varchar(80)      NOT NULL DEFAULT '' COMMENT '钩子名称',
    `info`        text COMMENT '钩子描述',
    `status`      int(1)           NOT NULL DEFAULT '1' COMMENT '是否启用',
    `list`        int(11)          NOT NULL DEFAULT '0' COMMENT '排序值',
    `params_info` text
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4 COMMENT ='接口(钩子)列表';

INSERT INTO `ha_system_event`
VALUES (1, 'AppInit', '应用初始化标签位', 1, 0, NULL);
INSERT INTO `ha_system_event`
VALUES (2, 'HttpRun', '应用开始标签位', 1, 0, NULL);
INSERT INTO `ha_system_event`
VALUES (3, 'HttpEnd', '应用结束标签位', 1, 0, NULL);
INSERT INTO `ha_system_event`
VALUES (4, 'LogWrite', '日志write方法标签位', 1, 0, NULL);
INSERT INTO `ha_system_event`
VALUES (5, 'RouteLoaded', '路由加载完成', 1, 0, NULL);
INSERT INTO `ha_system_event`
VALUES (6, 'LogRecord', '日志记录', 1, 0, NULL);
INSERT INTO `ha_system_event`
VALUES (7, 'HomeIndex', '网站首页', 1, 0, '无');
INSERT INTO `ha_system_event`
VALUES (8, 'ContentAddBefore', '内容添加前', 1, 0, 'POST数据');
INSERT INTO `ha_system_event`
VALUES (9, 'ContentAddAfter', '内容添加后', 1, 0, 'POST数据,无数据回传');
INSERT INTO `ha_system_event`
VALUES (10, 'ContentEditBefore', '内容编辑前', 1, 0, 'POST数据');
INSERT INTO `ha_system_event`
VALUES (11, 'ContentEditAfter', '内容编辑后', 1, 0, 'POST数据,无数据回传');
INSERT INTO `ha_system_event`
VALUES (12, 'UserRegister', '用户注册后', 1, 0, '用户模型');
INSERT INTO `ha_system_event`
VALUES (13, 'UserLogin', '用户登录后', 1, 0, '用户模型');

CREATE TABLE `ha_system_event_listen`
(
    `id`      int(11) UNSIGNED NOT NULL,
    `event_key`   varchar(50)      NOT NULL COMMENT '所归属的接口关键字',
    `plugin_key`  varchar(50)               DEFAULT NULL COMMENT '所归属的插件关键字,也即目录名',
    `event_class` varchar(80)      NOT NULL COMMENT '钩子运行的类名',
    `info`        varchar(255)     NOT NULL COMMENT '此钩子插件能实现的功能描述',
    `status`      int(1)           NOT NULL DEFAULT '1' COMMENT '是否启用',
    `list`        int(11)          NOT NULL DEFAULT '0' COMMENT '执行的先后顺序',
    `author`      varchar(80)               DEFAULT NULL COMMENT '开发者',
    `author_url`  varchar(120)              DEFAULT NULL COMMENT '开发者网站',
    `version` varchar(60) DEFAULT NULL COMMENT '版本信息'
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4 COMMENT ='事件监听';

CREATE TABLE `ha_system_feedback`
(
    `id`       int(11) NOT NULL COMMENT '主键ID',
    `uid`          int(11)               DEFAULT NULL COMMENT '用户ID (可选，匿名用户可以为空)',
    `contact_info` varchar(255)          DEFAULT NULL COMMENT '联系方式 (如邮箱、电话等)',
    `category`     int(11)      NOT NULL DEFAULT '0' COMMENT '类别',
    `title`        varchar(255) NOT NULL COMMENT '标题',
    `page_url`     varchar(500) NOT NULL COMMENT '举报页面',
    `content`      text         NOT NULL COMMENT '内容',
    `status`       tinyint(1)   NOT NULL DEFAULT '0' COMMENT '状态 (0: 待处理, 1: 已处理)',
    `create_time`  int(11)               DEFAULT '0' COMMENT '创建时间',
    `update_time`  int(11)               DEFAULT NULL COMMENT '更新时间',
    `handled_by`   int(11)               DEFAULT NULL COMMENT '处理人ID (可选)',
    `handled_time` int(11)               DEFAULT NULL COMMENT '处理时间',
    `response` text COMMENT '回复内容 (管理员对用户的回复)'
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4 COMMENT ='举报/反馈表';

CREATE TABLE `ha_system_icon`
(
    `id`     int(11) NOT NULL,
    `path`        varchar(255) NOT NULL,
    `url`         varchar(255) NOT NULL,
    `title`       varchar(64)           DEFAULT NULL COMMENT '名称',
    `is_show`     int(1)       NOT NULL DEFAULT '0' COMMENT '是否后台引用显示',
    `name`        varchar(100) NOT NULL COMMENT '字体名称',
    `prefix`      varchar(50)  NOT NULL,
    `create_time` int(11)      NOT NULL DEFAULT '0',
    `update_time` int(11)      NOT NULL DEFAULT '0',
    `list`        int(11)               DEFAULT '0' COMMENT '排序',
    `status` int(11) DEFAULT '1' COMMENT '状态'
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4;

INSERT INTO `ha_system_icon`
VALUES (1, 'public/static/libs/layui/css/layui.css', '/static/libs/layui/css/layui.css', 'layui', 0, 'layui-icon',
        'layui-icon-', 1732974203, 1776918005, 15, 1);
INSERT INTO `ha_system_icon`
VALUES (3, 'public/static/libs/icon/icon.css', '/static/libs/icon/icon.css', '阿里自选', 1, 'iconfont', 'icon-',
        1734400900, 1776918046, 17, 1);

CREATE TABLE `ha_system_jobs`
(
    `id`             int(11) UNSIGNED NOT NULL,
    `queue`          varchar(255)        DEFAULT NULL,
    `payload`        longtext,
    `attempts`       tinyint(4) UNSIGNED DEFAULT NULL,
    `reserve_time`   int(11) UNSIGNED    DEFAULT NULL,
    `available_time` int(11) UNSIGNED    DEFAULT NULL,
    `create_time`    int(11) UNSIGNED    DEFAULT NULL
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4;

CREATE TABLE `ha_system_jobs_failed`
(
    `id`        int(11) UNSIGNED NOT NULL,
    `connection` text,
    `queue`      text,
    `payload`    longtext,
    `exception`  longtext,
    `fail_time` timestamp        NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4;

CREATE TABLE `ha_system_links`
(
    `id`          int(11) UNSIGNED NOT NULL,
    `cid`         int(11)                   DEFAULT '0' COMMENT '分类id',
    `type`        int(11)                   DEFAULT '0' COMMENT '友链类型',
    `title`       varchar(255)              DEFAULT NULL COMMENT '网站标题',
    `url`         varchar(500)              DEFAULT NULL COMMENT '网站链接',
    `list`        int(11)                   DEFAULT '0' COMMENT '排序',
    `qq`          varchar(255)              DEFAULT NULL COMMENT '联系方式',
    `status`      int(11)                   DEFAULT '1' COMMENT '状态(1正常 0隐藏)',
    `start_time`  datetime                  DEFAULT NULL COMMENT '开始日期',
    `end_time`    datetime                  DEFAULT NULL COMMENT '结束日期',
    `is_long`     int(1)           NOT NULL DEFAULT '0',
    `create_time` int(10) UNSIGNED DEFAULT NULL,
    `update_time` int(10) UNSIGNED DEFAULT NULL
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4 COMMENT ='友情链接';

INSERT INTO `ha_system_links`
VALUES (1, 1, 1, '星座之家', 'https://www.xingzuohome.com/', 0, '123789', 1, '2025-01-06 11:45:42',
        '2025-01-06 11:45:42', 0, 1736135142, 1736135142);

CREATE TABLE `ha_system_menu`
(
    `id`     int(11) NOT NULL,
    `pid`    int(11)      DEFAULT '0' COMMENT '父级栏目ID',
    `title`  varchar(64)  DEFAULT NULL COMMENT '菜单名称',
    `icon`   varchar(64)  DEFAULT NULL,
    `slot`   varchar(64)  DEFAULT '' COMMENT '菜单扩展标记 用于模块插入菜单',
    `node`   varchar(128) DEFAULT NULL COMMENT '节点',
    `params` varchar(512) DEFAULT NULL COMMENT '参数',
    `class`  int(11)      DEFAULT '1' COMMENT '类型 1节点 2链接',
    `list`   int(11)      DEFAULT '0' COMMENT '排序',
    `status` int(11) DEFAULT '1' COMMENT '状态'
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4 COMMENT ='系统菜单';

INSERT INTO `ha_system_menu`
VALUES (1, 0, '系统管理', 'layui-icon layui-icon-set', 'system', '#', '', 1, 9000, 1);
INSERT INTO `ha_system_menu`
VALUES (2, 1, '设置管理', 'layui-icon layui-icon-set', 'system_config', '#', '', 1, 1000, 1);
INSERT INTO `ha_system_menu`
VALUES (3, 2, '系统设置', '', NULL, 'system/setting/index', '', 1, 800, 1);
INSERT INTO `ha_system_menu`
VALUES (4, 24, '后台菜单', '', NULL, 'system/menu/index', '', 1, 700, 1);
INSERT INTO `ha_system_menu`
VALUES (5, 0, '用户管理', 'layui-icon layui-icon-username', 'user', '#', '', 1, 1000, 1);
INSERT INTO `ha_system_menu`
VALUES (6, 5, '用户信息', 'layui-icon layui-icon-username', 'user_info', '#', '', 1, 900, 1);
INSERT INTO `ha_system_menu`
VALUES (7, 6, '用户资料', '', NULL, 'user/info/index', '', 1, 800, 1);
INSERT INTO `ha_system_menu`
VALUES (8, 24, '图标管理', '', NULL, 'system/icon/index', '', 1, 900, 1);
INSERT INTO `ha_system_menu`
VALUES (9, 2, '设置分组', '', NULL, 'system/configGroup/index', '', 1, 100, 1);
INSERT INTO `ha_system_menu`
VALUES (10, 0, '内容模块', 'layui-icon layui-icon-list', 'content', '#', '', 1, 11, 1);
INSERT INTO `ha_system_menu`
VALUES (12, 0, '扩展功能', 'layui-icon layui-icon-slider', 'ext', '#', '', 1, 11, 1);
INSERT INTO `ha_system_menu`
VALUES (13, 6, '用户权限', 'layui-icon layui-icon-vercode', NULL, 'user/auth/index', '', 1, 0, 1);
INSERT INTO `ha_system_menu`
VALUES (14, 24, '文件管理', 'layui-icon layui-icon-folder', NULL, 'system/attachment/index', '', 1, 0, 1);
INSERT INTO `ha_system_menu`
VALUES (15, 1, '事件管理', 'layui-icon layui-icon-rate-half', 'system_event', '#', '', 1, 800, 1);
INSERT INTO `ha_system_menu`
VALUES (16, 15, '事件设置', '', NULL, 'system/event/index', '', 1, 0, 1);
INSERT INTO `ha_system_menu`
VALUES (17, 15, '事件监听', '', NULL, 'system/eventListen/index', '', 1, 0, 1);
INSERT INTO `ha_system_menu`
VALUES (24, 1, '系统功能', 'layui-icon layui-icon-slider', 'system_ext', '#', '', 1, 900, 1);
INSERT INTO `ha_system_menu`
VALUES (25, 2, '设置字段', '', NULL, 'system/config/index', '', 1, 0, 1);
INSERT INTO `ha_system_menu`
VALUES (26, 24, '系统模块', '', NULL, 'system/module/index', '', 1, 0, 1);
INSERT INTO `ha_system_menu`
VALUES (27, 12, '系统扩展', 'layui-icon layui-icon-cols', 'ext_sys', '#', '', 1, 0, 1);
INSERT INTO `ha_system_menu`
VALUES (28, 27, '友情链接', '', NULL, 'system/links/index', '', 1, 0, 1);
INSERT INTO `ha_system_menu`
VALUES (29, 27, '投诉反馈', '', NULL, 'system/feedback/index', '', 1, 0, 1);
INSERT INTO `ha_system_menu`
VALUES (30, 5, '用户功能', 'layui-icon layui-icon-survey', 'user_ext', '#', '', 1, 0, 1);
INSERT INTO `ha_system_menu`
VALUES (31, 30, '用户收藏', '', NULL, 'user/fav/index', '', 1, 0, 1);
INSERT INTO `ha_system_menu`
VALUES (32, 6, '用户组', '', NULL, 'user/group/index', '', 1, 0, 1);
INSERT INTO `ha_system_menu`
VALUES (33, 6, '积分记录', '', NULL, 'user/PointsLog/index', '', 1, 0, 1);
INSERT INTO `ha_system_menu`
VALUES (34, 1, '系统日志', 'layui-icon layui-icon-tips', 'system_log', '#', '', 1, 0, 1);
INSERT INTO `ha_system_menu`
VALUES (35, 34, '操作日志', '', NULL, 'system/OperationLog/index', '', 1, 0, 1);
INSERT INTO `ha_system_menu`
VALUES (36, 1, '网站管理', 'layui-icon layui-icon-website', 'system_site', '', '#', 1, 700, 1);
INSERT INTO `ha_system_menu`
VALUES (37, 36, '网站菜单', '', NULL, 'system/nav/index', '', 1, 0, 1);
INSERT INTO `ha_system_menu`
VALUES (38, 24, '计划任务', 'layui-icon layui-icon-senior', '', 'system/task/index', '', 1, 0, 1);
INSERT INTO `ha_system_menu`
VALUES (39, 24, 'SiteMap', 'layui-icon layui-icon-senior', '', 'system/sitemap/index', '', 1, 0, 1);
INSERT INTO `ha_system_menu`
VALUES (40, 27, 'IndexNow', '', '', 'system/indexNow/index', '', 1, 100, 1);
INSERT INTO `ha_system_menu`
VALUES (41, 42, '蜘蛛图表', '', '', 'system/spider/index', '', 1, 100, 1);
INSERT INTO `ha_system_menu`
VALUES (42, 12, '蜘蛛日志', 'layui-icon layui-icon-bot', 'spider', '#', '', 1, 0, 1);
INSERT INTO `ha_system_menu`
VALUES (43, 42, '蜘蛛明细', '', '', 'system/spiderLogs/index', '', 1, 0, 1);
INSERT INTO `ha_system_menu`
VALUES (44, 24, '二次验证', 'layui-icon layui-icon-vercode', NULL, 'user/totp/index', '', 1, 0, 1);

CREATE TABLE `ha_system_module`
(
    `id`          int(11) NOT NULL,
    `title`       varchar(64) DEFAULT '' COMMENT '模块名称',
    `dir`         varchar(64) DEFAULT '' COMMENT '模块标记/目录',
    `type`        int(11)     DEFAULT '1' COMMENT '模块类型 1为系统模块 2插件',
    `is_copy`     int(11)     DEFAULT '0' COMMENT '是否允许复制',
    `status`      int(11)     DEFAULT NULL COMMENT '状态 1正常 0禁用',
    `create_time` int(11)     DEFAULT '0' COMMENT '创建时间',
    `update_time` int(11) DEFAULT '0' COMMENT '修改时间'
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4 COMMENT ='系统模块';

INSERT INTO `ha_system_module`
VALUES (1, '系统核心', 'system', 1, 0, 1, 0, 0);

CREATE TABLE `ha_system_nav`
(
    `id`     int(11) NOT NULL,
    `pid`    int(11)      DEFAULT '0' COMMENT '父级栏目ID',
    `title`  varchar(64)  DEFAULT NULL COMMENT '菜单名称',
    `icon`   varchar(64)  DEFAULT NULL,
    `dir`    varchar(64)  DEFAULT '' COMMENT '链接分类标识',
    `url`    varchar(256) DEFAULT NULL COMMENT '链接地址',
    `target` varchar(16)  DEFAULT '_self' COMMENT '打开方式 _self, _blank 等',
    `node`   varchar(128) DEFAULT NULL COMMENT '节点',
    `params` varchar(512) DEFAULT NULL COMMENT '参数',
    `type`   int(11)      DEFAULT '1' COMMENT '类型 1节点 2链接',
    `class`  varchar(512) DEFAULT NULL COMMENT '自定义样式类',
    `list`   int(11)      DEFAULT '0' COMMENT '排序',
    `status` int(11)      DEFAULT '1' COMMENT '状态',
    `active` varchar(64) DEFAULT NULL COMMENT '菜单激活标记'
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4 COMMENT ='网站菜单导航';

INSERT INTO `ha_system_nav`
VALUES (1, 0, '首页', 'layui-icon layui-icon-home', 'pc', '/', '_self', '', '', 2, '', 0, 1, NULL);
INSERT INTO `ha_system_nav`
VALUES (2, 0, '测试栏目', '', 'pc', '/', '_blank', '', '', 2, '', 0, 1, NULL);
INSERT INTO `ha_system_nav`
VALUES (3, 2, '测试子栏目', '', 'pc', '/', '_blank', '', '', 2, '', 0, 1, NULL);
INSERT INTO `ha_system_nav`
VALUES (4, 0, '个人信息', 'layui-icon layui-icon-username', 'pc_user', '#', '', '', '', 2, '', 10000, 1, NULL);
INSERT INTO `ha_system_nav`
VALUES (5, 4, '我的信息', '', 'pc_user', '', '', 'user/index/main', '', 1, '', 1000, 1, NULL);
INSERT INTO `ha_system_nav`
VALUES (6, 4, '修改资料', '', 'pc_user', '', '', 'user/index/profile', '', 1, '', 0, 1, NULL);
INSERT INTO `ha_system_nav`
VALUES (7, 4, '修改密码', '', 'pc_user', '', '', 'user/index/pass', '', 1, '', 0, 1, NULL);
INSERT INTO `ha_system_nav`
VALUES (8, 4, '积分记录', '', 'pc_user', '', '', 'user/points_log/index', '', 1, '', 0, 1, NULL);
INSERT INTO `ha_system_nav`
VALUES (9, 4, '登录记录', '', 'pc_user', '', '', 'user/login_log/index', '', 1, '', 0, 1, NULL);
INSERT INTO `ha_system_nav`
VALUES (10, 4, '第三方账号', '', 'pc_user', '', '', 'user/index/oauth', '', 1, '', 30, 1, NULL);
INSERT INTO `ha_system_nav`
VALUES (16, 4, '认证手机号', '', 'pc_user', '', '', 'user/index/mobile', '', 1, '', 60, 1, NULL);

CREATE TABLE `ha_system_operation_log`
(
    `id`          int(10) UNSIGNED NOT NULL COMMENT '主键ID',
    `uid`         int(10) UNSIGNED NOT NULL COMMENT '管理员ID',
    `node`        varchar(255)     NOT NULL COMMENT '操作节点',
    `desc`        text COMMENT '操作描述',
    `ip`          varchar(45)      NOT NULL COMMENT '操作时的IP地址',
    `user_agent`  text COMMENT '操作时的User-Agent信息',
    `create_time` int(10) UNSIGNED NOT NULL DEFAULT '0' COMMENT '操作时间戳'
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4 COMMENT ='系统操作日志表';

CREATE TABLE `ha_system_sitemap`
(
    `id`          int(11) UNSIGNED NOT NULL,
    `module`      varchar(64)      NOT NULL COMMENT '模块',
    `class`       varchar(255)     DEFAULT NULL COMMENT '数据类型',
    `url`         varchar(2555)    NOT NULL COMMENT '生成url',
    `type`        varchar(255)     NOT NULL COMMENT '地图类型',
    `domain`      varchar(255)     DEFAULT '',
    `create_time` int(10) UNSIGNED DEFAULT NULL
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4;

CREATE TABLE `ha_system_spider_date`
(
    `id`           bigint(20) UNSIGNED NOT NULL,
    `date`         date                NOT NULL COMMENT '统计日期',
    `name`         varchar(255)        NOT NULL COMMENT '蜘蛛名称',
    `total_visits` int(10) UNSIGNED    NOT NULL DEFAULT '0' COMMENT '访问次数',
    `unique_urls`  int(11)                      DEFAULT '0' COMMENT '访问的不同 URL 数量'
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4;

CREATE TABLE `ha_system_spider_hourly`
(
    `id`           bigint(20) UNSIGNED NOT NULL,
    `name`         varchar(50)         NOT NULL COMMENT '蜘蛛名称（如 Google、百度）',
    `date`         date                NOT NULL COMMENT '统计日期',
    `hour`         tinyint(3) UNSIGNED NOT NULL COMMENT '统计小时（0~23）',
    `total_visits` int(10) UNSIGNED    NOT NULL DEFAULT '0' COMMENT '总访问次数',
    `unique_urls`  int(10) UNSIGNED    NOT NULL DEFAULT '0' COMMENT '访问的不同URL数量'
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4 COMMENT ='每小时蜘蛛抓取数据统计';

CREATE TABLE `ha_system_spider_logs`
(
    `id`          bigint(20) UNSIGNED NOT NULL,
    `name`        varchar(128)        NOT NULL COMMENT '蜘蛛名称，如 Googlebot',
    `url`         varchar(512)        NOT NULL COMMENT '访问的 URL',
    `ip`          varchar(45)         NOT NULL COMMENT 'IP 地址',
    `module`      varchar(64)                  DEFAULT NULL COMMENT '模块',
    `domain`      varchar(255)                 DEFAULT NULL COMMENT '抓取域名',
    `user_agent`  text                NOT NULL COMMENT 'User-Agent 字符串',
    `referer`     varchar(200)                 DEFAULT NULL,
    `device`      int(1)              NOT NULL DEFAULT '0' COMMENT '设备 1pc 2移动',
    `create_time` int(11)                      DEFAULT '0'
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4;

CREATE TABLE `ha_system_tasks`
(
    `id`          int(11) NOT NULL,
    `title`       char(50)           DEFAULT NULL COMMENT '任务名称',
    `exptime`     char(200) NOT NULL DEFAULT '* * * * *' COMMENT '任务周期',
    `task`        text COMMENT '任务命令',
    `data`        longtext COMMENT '附加参数',
    `list`        int(11)   NOT NULL DEFAULT '0' COMMENT '排序',
    `count`       int(11)   NOT NULL DEFAULT '0' COMMENT '执行次数',
    `last_time`   datetime           DEFAULT NULL COMMENT '最后执行时间',
    `next_time`   datetime           DEFAULT NULL COMMENT '下次执行时间',
    `status`      int(1)    NOT NULL DEFAULT '1' COMMENT '任务状态',
    `output_msg`  text,
    `create_time` int(11)            DEFAULT NULL COMMENT '创建时间',
    `update_time` int(11) DEFAULT NULL COMMENT '更新时间'
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4;

INSERT INTO `ha_system_tasks`
VALUES (1, 'indexNow推送', '46 */4 * * *', '\\mowzs\\cms\\task\\IndexNow', NULL, 0, 0, NULL, NULL, 1, NULL, 1776861707,
        1776861707);

CREATE TABLE `ha_system_tasks_log`
(
    `id`          int(10) UNSIGNED NOT NULL,
    `task_id`     int(11)          NOT NULL DEFAULT '0' COMMENT '任务ID',
    `type`        varchar(20)      NOT NULL DEFAULT 'cron' COMMENT '触发类型：cron/manual',
    `status`      varchar(20)      NOT NULL DEFAULT 'success' COMMENT '状态：success/fail/skipped',
    `output`      text COMMENT '输出内容',
    `error_msg`   text COMMENT '错误信息',
    `cost_time`   decimal(10, 2)   NOT NULL DEFAULT '0.00' COMMENT '耗时（秒）',
    `create_time` datetime                  DEFAULT NULL COMMENT '执行时间'
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4 COMMENT ='任务执行日志表';

CREATE TABLE `ha_system_upgrade_log`
(
    `id`          int(11) NOT NULL,
    `module`      varchar(64)  DEFAULT NULL COMMENT '所属模块',
    `filename`    varchar(128) DEFAULT NULL,
    `create_time` int(11) DEFAULT NULL COMMENT '升级日期'
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4 COMMENT ='升级日志';

CREATE TABLE `ha_user_auth`
(
    `id`     int(11) NOT NULL COMMENT 'ID',
    `title`        varchar(64) DEFAULT NULL COMMENT '权限组',
    `desc`         text COMMENT '说明',
    `nodes`        longtext COMMENT '权限节点',
    `is_authorize` int(11)     DEFAULT '0' COMMENT '后台权限',
    `status` int(11) DEFAULT '1' COMMENT '状态'
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4 COMMENT ='权限组';

CREATE TABLE `ha_user_fav`
(
    `id`          int(11) UNSIGNED    NOT NULL COMMENT '主键ID',
    `uid`         int(11) UNSIGNED    NOT NULL COMMENT '用户ID',
    `module`        varchar(50)         NOT NULL COMMENT '模块名称 (如文章、商品等)',
    `mid`         int(11) UNSIGNED    NOT NULL COMMENT '模型ID (对应模块中的内容ID)',
    `content_id`  bigint(20) UNSIGNED NOT NULL COMMENT '内容ID (具体收藏的内容ID)',
    `content_title` varchar(255)        NOT NULL COMMENT '内容标题',
    `content_url`   varchar(500)                 DEFAULT NULL COMMENT '内容链接 (可选)',
    `create_time` int(11) UNSIGNED             DEFAULT NULL COMMENT '收藏时间',
    `update_time` int(11) UNSIGNED             DEFAULT NULL COMMENT '更新时间',
    `status`      tinyint(1)          NOT NULL DEFAULT '1' COMMENT '状态 (1: 正常, 0: 已删除)'
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4 COMMENT ='收藏记录表';

CREATE TABLE `ha_user_group`
(
    `id`             int(10) UNSIGNED    NOT NULL COMMENT '主键ID',
    `name`           varchar(64)         NOT NULL COMMENT '用户组名称',
    `desc`           text COMMENT '用户组描述',
    `status`         tinyint(1) UNSIGNED NOT NULL DEFAULT '1' COMMENT '状态 (1: 正常, 0: 禁用)',
    `create_time`    int(10) UNSIGNED    NOT NULL DEFAULT '0' COMMENT '创建时间戳',
    `update_time`    int(10) UNSIGNED    NOT NULL DEFAULT '0' COMMENT '更新时间戳',
    `upgrade_points` int(10) UNSIGNED    NOT NULL DEFAULT '0' COMMENT '升级所需积分',
    `upgrade_day`    int(10) UNSIGNED    NOT NULL DEFAULT '0' COMMENT '升级有效时长 (天)'
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4 COMMENT ='用户组表';

CREATE TABLE `ha_user_group_upgrade_log`
(
    `id`            int(10) UNSIGNED NOT NULL COMMENT '主键ID',
    `uid`           int(10) UNSIGNED NOT NULL COMMENT '用户ID',
    `from_group_id` int(10) UNSIGNED NOT NULL COMMENT '原用户组ID',
    `to_group_id`   int(10) UNSIGNED NOT NULL COMMENT '目标用户组ID',
    `points_used`   int(10) UNSIGNED NOT NULL DEFAULT '0' COMMENT '使用的积分',
    `duration`      int(10) UNSIGNED NOT NULL DEFAULT '0' COMMENT '升级有效时长 (秒)',
    `valid_until`   int(10) UNSIGNED NOT NULL DEFAULT '0' COMMENT '有效期截止时间戳',
    `create_time`   int(10) UNSIGNED NOT NULL DEFAULT '0' COMMENT '创建时间戳'
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4 COMMENT ='用户组升级日志表';

CREATE TABLE `ha_user_info`
(
    `id`            int(11)          NOT NULL COMMENT 'ID',
    `username`      varchar(64)      NOT NULL COMMENT '用户名',
    `password`      varchar(64)               DEFAULT '' COMMENT '密码',
    `mobile`        varchar(18)               DEFAULT '' COMMENT '手机号',
    `mobile_verified`    tinyint(1) NOT NULL DEFAULT '0' COMMENT '手机号是否已核验',
    `mobile_verified_at` int(11)             DEFAULT NULL COMMENT '手机号核验时间',
    `nickname`      varchar(64)               DEFAULT '' COMMENT '昵称',
    `group_id`      int(11)                   DEFAULT '1' COMMENT '用户组',
    `auth_id`       int(11)                   DEFAULT '0' COMMENT '权限组',
    `login_num`     int(11)                   DEFAULT '0' COMMENT '登陆次数',
    `last_time`     int(11)                   DEFAULT '0' COMMENT '最近登录时间',
    `last_ip`       varchar(64)               DEFAULT NULL COMMENT '最近登录IP',
    `status`        tinyint(4)                DEFAULT '1' COMMENT '用户状态',
    `points`        int(10) UNSIGNED NOT NULL DEFAULT '0' COMMENT '用户积分',
    `avatar`        varchar(500)              DEFAULT NULL COMMENT '头像',
    `describe`      text COMMENT '签名',
    `sex`           tinyint(4)                DEFAULT '0' COMMENT '性别',
    `create_time`   int(11)                   DEFAULT '0',
    `update_time`   int(11)                   DEFAULT '0',
    `birthday`      date                      DEFAULT NULL COMMENT '生日',
    `totp_secret`   varchar(64)               DEFAULT NULL COMMENT 'TOTP 密钥(Base32)',
    `totp_enabled`  tinyint(1)       NOT NULL DEFAULT '0' COMMENT '二次验证是否启用',
    `totp_bound_at` int(11)                   DEFAULT NULL COMMENT '二次验证绑定时间'
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4 COMMENT ='用户表';

CREATE TABLE `ha_user_login_log`
(
    `id`          int(11) NOT NULL,
    `ip`          varchar(64) DEFAULT '',
    `uid`         int(11)     DEFAULT '0' COMMENT '用户id',
    `create_time` int(11) DEFAULT NULL COMMENT '登录时间'
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4 COMMENT ='登录日志';

CREATE TABLE `ha_user_oauth`
(
    `id`          int(11) NOT NULL,
    `uid`         int(11)     NOT NULL COMMENT '用户id',
    `type`        varchar(64) NOT NULL COMMENT 'oauth类型',
    `openid`      varchar(64) NOT NULL COMMENT '唯一码',
    `unionid`  varchar(64)  NOT NULL DEFAULT '' COMMENT '第三方统一ID',
    `nickname` varchar(64)  NOT NULL DEFAULT '' COMMENT '第三方昵称',
    `avatar`   varchar(500) NOT NULL DEFAULT '' COMMENT '第三方头像',
    `create_time` int(11)     NOT NULL DEFAULT '0' COMMENT '创建日期',
    `update_time` int(11) NOT NULL DEFAULT '0' COMMENT '更新日期'
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4 COMMENT ='快捷登录';

CREATE TABLE `ha_user_points_log`
(
    `id`          int(10) UNSIGNED NOT NULL COMMENT '主键ID',
    `uid`         int(10) UNSIGNED NOT NULL COMMENT '用户ID',
    `points`      int(11)          NOT NULL DEFAULT '0' COMMENT '积分变动值 (正数为增加，负数为扣减)',
    `type`        varchar(32)      NOT NULL COMMENT '积分变动类型 (如：签到、消费、升级等)',
    `desc`        text COMMENT '积分变动描述',
    `create_time` int(10) UNSIGNED NOT NULL DEFAULT '0' COMMENT '创建时间戳'
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4 COMMENT ='用户积分记录表';


ALTER TABLE `ha_system_attachment`
    ADD PRIMARY KEY (`id`),
    ADD KEY `system_attachment_ext_index` (`ext`);

ALTER TABLE `ha_system_config`
    ADD PRIMARY KEY (`id`),
    ADD KEY `type` (`type`),
    ADD KEY `group` (`group_id`),
    ADD KEY `system_config_status_index` (`status`),
    ADD KEY `system_config_module_index` (`module`);

ALTER TABLE `ha_system_config_group`
    ADD PRIMARY KEY (`id`);

ALTER TABLE `ha_system_event`
    ADD PRIMARY KEY (`id`),
    ADD KEY `idx_site_event_name` (`name`),
    ADD KEY `system_event_status_index` (`status`);

ALTER TABLE `ha_system_event_listen`
    ADD PRIMARY KEY (`id`),
    ADD KEY `idx_site_event_plugin_event_key` (`event_key`),
    ADD KEY `idx_site_event_plugin_plugin_key` (`plugin_key`),
    ADD KEY `idx_site_event_plugin_sort` (`list`),
    ADD KEY `idx_site_event_plugin_status` (`status`);

ALTER TABLE `ha_system_feedback`
    ADD PRIMARY KEY (`id`),
    ADD KEY `idx_status` (`status`),
    ADD KEY `idx_user_id` (`id`),
    ADD KEY `idx_handled_by` (`handled_by`);

ALTER TABLE `ha_system_icon`
    ADD PRIMARY KEY (`id`);

ALTER TABLE `ha_system_jobs`
    ADD PRIMARY KEY (`id`),
    ADD KEY `queue` (`queue`);

ALTER TABLE `ha_system_jobs_failed`
    ADD PRIMARY KEY (`id`);

ALTER TABLE `ha_system_links`
    ADD PRIMARY KEY (`id`),
    ADD KEY `idx_site_link_cid` (`cid`),
    ADD KEY `is_long` (`is_long`);

ALTER TABLE `ha_system_menu`
    ADD PRIMARY KEY (`id`),
    ADD KEY `system_menu_node_index` (`node`),
    ADD KEY `system_menu_status_index` (`status`);

ALTER TABLE `ha_system_module`
    ADD PRIMARY KEY (`id`);

ALTER TABLE `ha_system_nav`
    ADD PRIMARY KEY (`id`),
    ADD KEY `ha_system_nav_dir_index` (`dir`),
    ADD KEY `ha_system_nav_pid_index` (`pid`);

ALTER TABLE `ha_system_operation_log`
    ADD PRIMARY KEY (`id`),
    ADD KEY `system_operation_log_admin_id_index` (`uid`),
    ADD KEY `system_operation_log_create_time_index` (`create_time`);

ALTER TABLE `ha_system_sitemap`
    ADD PRIMARY KEY (`id`),
    ADD KEY `idx_site_sitemap_module` (`module`),
    ADD KEY `idx_site_sitemap_type` (`type`(191));

ALTER TABLE `ha_system_spider_date`
    ADD PRIMARY KEY (`id`),
    ADD UNIQUE KEY `date_spider` (`date`, `name`);

ALTER TABLE `ha_system_spider_hourly`
    ADD PRIMARY KEY (`id`),
    ADD KEY `idx_stat_date_spider` (`date`, `name`),
    ADD KEY `idx_spider_name` (`name`),
    ADD KEY `ha_system_spider_hourly_hour_index` (`hour`);

ALTER TABLE `ha_system_spider_logs`
    ADD PRIMARY KEY (`id`),
    ADD KEY `ha_system_spider_logs_name_index` (`name`),
    ADD KEY `ha_system_spider_logs_module_index` (`module`),
    ADD KEY `domain` (`domain`),
    ADD KEY `referer` (`referer`),
    ADD KEY `device` (`device`);

ALTER TABLE `ha_system_tasks`
    ADD PRIMARY KEY (`id`),
    ADD KEY `ha_system_tasks_list_index` (`list`),
    ADD KEY `ha_system_tasks_next_time_index` (`next_time`),
    ADD KEY `ha_system_tasks_status_index` (`status`);

ALTER TABLE `ha_system_tasks_log`
    ADD PRIMARY KEY (`id`),
    ADD KEY `task_id` (`task_id`);

ALTER TABLE `ha_system_upgrade_log`
    ADD PRIMARY KEY (`id`),
    ADD KEY `ha_system_upgrade_log_filename_index` (`filename`),
    ADD KEY `ha_system_upgrade_log_module_index` (`module`);

ALTER TABLE `ha_user_auth`
    ADD PRIMARY KEY (`id`);

ALTER TABLE `ha_user_fav`
    ADD PRIMARY KEY (`id`),
    ADD KEY `idx_uid` (`uid`),
    ADD KEY `idx_module_mid` (`module`, `mid`),
    ADD KEY `idx_content_id` (`content_id`),
    ADD KEY `idx_status` (`status`);

ALTER TABLE `ha_user_group`
    ADD PRIMARY KEY (`id`),
    ADD UNIQUE KEY `user_group_name_uindex` (`name`),
    ADD KEY `user_group_status_create_time_index` (`status`, `create_time`);

ALTER TABLE `ha_user_group_upgrade_log`
    ADD PRIMARY KEY (`id`),
    ADD KEY `user_group_upgrade_log_user_id_index` (`uid`),
    ADD KEY `user_group_upgrade_log_create_time_index` (`create_time`);

ALTER TABLE `ha_user_info`
    ADD PRIMARY KEY (`id`),
    ADD UNIQUE KEY `user_info_username_uindex` (`username`),
    ADD UNIQUE KEY `user_info_mobile_uindex` (`mobile`),
    ADD KEY `user_info_create_time_index` (`create_time`),
    ADD KEY `user_info_last_time_index` (`last_time`);

ALTER TABLE `ha_user_login_log`
    ADD PRIMARY KEY (`id`),
    ADD KEY `ha_user_login_log_create_time_index` (`create_time`),
    ADD KEY `ha_user_login_log_uid_index` (`uid`);

ALTER TABLE `ha_user_oauth`
    ADD PRIMARY KEY (`id`),
    ADD UNIQUE KEY `uk_type_openid` (`type`, `openid`),
    ADD KEY `typeanduid` (`type`, `uid`),
    ADD KEY `idx_type_unionid` (`type`, `unionid`);

ALTER TABLE `ha_user_points_log`
    ADD PRIMARY KEY (`id`),
    ADD KEY `user_points_log_user_id_index` (`uid`),
    ADD KEY `user_points_log_create_time_index` (`create_time`);


ALTER TABLE `ha_system_attachment`
    MODIFY `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `ha_system_config`
    MODIFY `id` int(11) NOT NULL AUTO_INCREMENT,
    AUTO_INCREMENT = 62;

ALTER TABLE `ha_system_config_group`
    MODIFY `id` int(11) NOT NULL AUTO_INCREMENT,
    AUTO_INCREMENT = 11;

ALTER TABLE `ha_system_event`
    MODIFY `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
    AUTO_INCREMENT = 14;

ALTER TABLE `ha_system_event_listen`
    MODIFY `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `ha_system_feedback`
    MODIFY `id` int(11) NOT NULL AUTO_INCREMENT COMMENT '主键ID';

ALTER TABLE `ha_system_icon`
    MODIFY `id` int(11) NOT NULL AUTO_INCREMENT,
    AUTO_INCREMENT = 4;

ALTER TABLE `ha_system_jobs`
    MODIFY `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `ha_system_jobs_failed`
    MODIFY `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `ha_system_links`
    MODIFY `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
    AUTO_INCREMENT = 2;

ALTER TABLE `ha_system_menu`
    MODIFY `id` int(11) NOT NULL AUTO_INCREMENT,
    AUTO_INCREMENT = 45;

ALTER TABLE `ha_system_module`
    MODIFY `id` int(11) NOT NULL AUTO_INCREMENT,
    AUTO_INCREMENT = 2;

ALTER TABLE `ha_system_nav`
    MODIFY `id` int(11) NOT NULL AUTO_INCREMENT,
    AUTO_INCREMENT = 10;

ALTER TABLE `ha_system_operation_log`
    MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '主键ID';

ALTER TABLE `ha_system_sitemap`
    MODIFY `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `ha_system_spider_date`
    MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `ha_system_spider_hourly`
    MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `ha_system_spider_logs`
    MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `ha_system_tasks`
    MODIFY `id` int(11) NOT NULL AUTO_INCREMENT,
    AUTO_INCREMENT = 2;

ALTER TABLE `ha_system_tasks_log`
    MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `ha_system_upgrade_log`
    MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `ha_user_auth`
    MODIFY `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'ID';

ALTER TABLE `ha_user_fav`
    MODIFY `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '主键ID';

ALTER TABLE `ha_user_group`
    MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '主键ID',
    AUTO_INCREMENT = 2;

ALTER TABLE `ha_user_group_upgrade_log`
    MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '主键ID';

ALTER TABLE `ha_user_info`
    MODIFY `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'ID';

ALTER TABLE `ha_user_login_log`
    MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `ha_user_oauth`
    MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `ha_user_points_log`
    MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '主键ID';
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT = @OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS = @OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION = @OLD_COLLATION_CONNECTION */;
