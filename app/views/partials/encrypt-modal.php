<?php /** 统一加密内容启封弹窗（日志 / 相册 / 网盘共用；口令由服务器校验） */ ?>
<div id="encrypt-password-modal" class="modal-overlay encrypt-modal hidden">
  <div class="album-unlock-modal modal-paper-bg">
    <div class="corner-border corner-tl"></div>
    <div class="corner-border corner-tr"></div>
    <div class="corner-border corner-bl"></div>
    <div class="corner-border corner-br"></div>
    <h3 class="modal-title font-calli" id="encrypt-heading">密文启封</h3>
    <p id="encrypt-title" class="modal-subtitle">加密内容</p>
    <input id="encrypt-input" type="password" class="underline-input" placeholder="请输入口令..." autocomplete="off">
    <p id="encrypt-error" class="encrypt-error hidden" role="alert"></p>
    <button type="button" class="unlock-btn" id="encrypt-submit"><span class="btn-text">启封</span><span class="btn-text-hover">阅</span></button>
    <button type="button" class="close-btn" id="encrypt-cancel" aria-label="关闭"><i class="ph ph-x"></i></button>
  </div>
</div>
