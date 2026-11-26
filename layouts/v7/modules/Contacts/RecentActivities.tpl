{*+**********************************************************************************
* Lịch sử cập nhật (Updates) — bản riêng cho module Contacts.
* Cùng logic với layouts/v7/modules/Vtiger/RecentActivities.tpl nhưng render
* theo card hiện đại: avatar người thao tác · tên field dạng chip · cũ → mới.
*
* Bắt buộc giữ nguyên cấu trúc DOM + id/class mà JS/CSS của Vtiger đang dùng
* (QuickPreview cũng include chính file này cho module Contacts):
*   #updates · #updatesCurrentPage · #more_button · #moreLink
*   .recentActivitiesContainer · .updates_timeline
*   .update_time · .update_icon · .update_info · .updateInfoContainer
*   .update-name · .update-from · .update-to · .field-name · .moreRecentUpdates
*   Thứ tự phần tử trong <li>: update_time → update_icon → update_info
*************************************************************************************}
{strip}
<div class="recentActivitiesContainer mk-contact-history" id="updates">
    <input type="hidden" id="updatesCurrentPage" value="{$PAGING_MODEL->get('page')}"/>
    <div class="history mk-contact-history__body">
        {if !empty($RECENT_ACTIVITIES)}
            <ul class="updates_timeline mk-contact-history__list">
                {foreach item=RECENT_ACTIVITY from=$RECENT_ACTIVITIES}
                    {assign var=PROCEED value= TRUE}
                    {if ($RECENT_ACTIVITY->isRelationLink()) or ($RECENT_ACTIVITY->isRelationUnLink())}
                        {assign var=RELATION value=$RECENT_ACTIVITY->getRelationInstance()}
                        {if !($RELATION->getLinkedRecord())}
                            {assign var=PROCEED value= FALSE}
                        {/if}
                    {/if}
                    {if $PROCEED}
                        {if $RECENT_ACTIVITY->isCreate()}
                            {assign var=USER_MODEL value=$RECENT_ACTIVITY->getModifiedBy()}
                            {assign var=IMAGE_DETAILS value=$USER_MODEL->getImageDetails()}
                            <li class="mk-contact-history__item mk-contact-history__item--create">
                                <time class="update_time mk-contact-history__time cursorDefault">
                                    <small title="{Vtiger_Util_Helper::formatDateTimeIntoDayString($RECENT_ACTIVITY->getParent()->get('createdtime'))}">
                                        {Vtiger_Util_Helper::formatDateDiffInStrings($RECENT_ACTIVITY->getParent()->get('createdtime'))}
                                    </small>
                                </time>
                                <div class="update_icon mk-contact-history__avatar">
                                    {if $IMAGE_DETAILS neq '' && $IMAGE_DETAILS[0] neq '' && $IMAGE_DETAILS[0].url eq ''}
                                        <i class="update_image vicon-vtigeruser"></i>
                                    {else}
                                        {foreach item=IMAGE_INFO from=$IMAGE_DETAILS}
                                            {if !empty($IMAGE_INFO.url)}
                                                <img class="update_image" src="{$IMAGE_INFO.url}" alt="{$RECENT_ACTIVITY->getModifiedBy()->getName()|escape}" />
                                            {/if}
                                        {/foreach}
                                    {/if}
                                </div>
                                <div class="update_info mk-contact-history__main">
                                    <h5 class="mk-contact-history__title">
                                        <span class="field-name">{$RECENT_ACTIVITY->getModifiedBy()->getName()}</span>
                                        <span class="mk-contact-history__verb">{vtranslate('LBL_CREATED', $MODULE_NAME)}</span>
                                    </h5>
                                </div>
                            </li>
                        {else if $RECENT_ACTIVITY->isUpdate()}
                            {assign var=USER_MODEL value=$RECENT_ACTIVITY->getModifiedBy()}
                            {assign var=IMAGE_DETAILS value=$USER_MODEL->getImageDetails()}
                            <li class="mk-contact-history__item mk-contact-history__item--update">
                                <time class="update_time mk-contact-history__time cursorDefault">
                                    <small title="{Vtiger_Util_Helper::formatDateTimeIntoDayString($RECENT_ACTIVITY->getActivityTime())}">
                                        {Vtiger_Util_Helper::formatDateDiffInStrings($RECENT_ACTIVITY->getActivityTime())}
                                    </small>
                                </time>
                                <div class="update_icon mk-contact-history__avatar">
                                    {if $IMAGE_DETAILS neq '' && $IMAGE_DETAILS[0] neq '' && $IMAGE_DETAILS[0].url eq ''}
                                        <i class="update_image vicon-vtigeruser"></i>
                                    {else}
                                        {foreach item=IMAGE_INFO from=$IMAGE_DETAILS}
                                            {if !empty($IMAGE_INFO.url)}
                                                <img class="update_image" src="{$IMAGE_INFO.url}" alt="{$RECENT_ACTIVITY->getModifiedBy()->getDisplayName()|escape}" />
                                            {/if}
                                        {/foreach}
                                    {/if}
                                </div>
                                <div class="update_info mk-contact-history__main">
                                    <h5 class="mk-contact-history__title">
                                        <span class="field-name">{$RECENT_ACTIVITY->getModifiedBy()->getDisplayName()}</span>
                                        <span class="mk-contact-history__verb">{vtranslate('LBL_UPDATED', $MODULE_NAME)}</span>
                                    </h5>
                                    {foreach item=FIELDMODEL from=$RECENT_ACTIVITY->getFieldInstances()}
                                        {assign var=FIELD_NAME value=$FIELDMODEL->getFieldInstance()->getName()}
                                        {assign var=FIELD_DATA_TYPE value=$FIELDMODEL->getFieldInstance()->getFieldDataType()}
                                        {assign var=PRE_DISPLAY_VALUE value=$FIELDMODEL->getDisplayValue(decode_html($FIELDMODEL->get('prevalue')))}
                                        {assign var=POST_DISPLAY_VALUE value=$FIELDMODEL->getDisplayValue(decode_html($FIELDMODEL->get('postvalue')))}

                                        {if in_array($FIELD_NAME,array('time_start','time_end')) && in_array($MODULE_NAME,array('Events','Calendar'))}
                                            {assign var=CALENDAR_RECORD_MODEL value=Vtiger_Record_Model::getInstanceById($RECORD_ID)}
                                            {assign var=PRE_DISPLAY_VALUE value={Calendar_Time_UIType::getModTrackerDisplayValue($FIELD_NAME,$FIELDMODEL->get('prevalue'),$CALENDAR_RECORD_MODEL)}}
                                            {assign var=POST_DISPLAY_VALUE value={Calendar_Time_UIType::getModTrackerDisplayValue($FIELD_NAME,$FIELDMODEL->get('postvalue'),$CALENDAR_RECORD_MODEL)}}
                                        {/if}

                                        {if $FIELDMODEL && $FIELDMODEL->getFieldInstance() && $FIELDMODEL->getFieldInstance()->isViewable() && $FIELDMODEL->getFieldInstance()->getDisplayType() neq '5'}
                                            {assign var=MK_FIELD_REMOVED value=($FIELDMODEL->get('postvalue') eq '' || ($FIELD_DATA_TYPE eq 'reference' && $FIELDMODEL->get('postvalue') eq '0'))}
                                            {assign var=MK_FIELD_HAS_BOTH value=($FIELDMODEL->get('prevalue') neq '' && $FIELDMODEL->get('postvalue') neq '' && !($FIELD_DATA_TYPE eq 'reference' && ($FIELDMODEL->get('postvalue') eq '0' || $FIELDMODEL->get('prevalue') eq '0')))}
                                            {assign var=MK_FIELD_HAS_NEW value=($FIELDMODEL->get('postvalue') neq '' && !($FIELD_DATA_TYPE eq 'reference' && $FIELDMODEL->get('postvalue') eq '0'))}
                                            <div class="updateInfoContainer mk-contact-history__field{if $MK_FIELD_REMOVED} is-removed{elseif $MK_FIELD_HAS_BOTH} is-changed{elseif $MK_FIELD_HAS_NEW} is-added{/if}">
                                                <div class="update-name mk-contact-history__field-name">
                                                    <span class="field-name">{vtranslate($FIELDMODEL->getName(),$MODULE_NAME)}</span>
                                                    {if $MK_FIELD_REMOVED}
                                                        <span class="mk-contact-history__note">{vtranslate('LBL_IS_REMOVED')}</span>
                                                    {/if}
                                                </div>
                                                {if $MK_FIELD_HAS_BOTH}
                                                    <div class="update-from mk-contact-history__from">
                                                        <em>{Vtiger_Util_Helper::toVtiger6SafeHTML($PRE_DISPLAY_VALUE)}</em>
                                                    </div>
                                                    <div class="update-to mk-contact-history__to">
                                                        <i class="mk-contact-history__arrow fa fa-arrow-right" aria-hidden="true"></i>
                                                        <em>{Vtiger_Util_Helper::toVtiger6SafeHTML($POST_DISPLAY_VALUE)}</em>
                                                    </div>
                                                {else if $MK_FIELD_REMOVED}
                                                    <div class="update-from mk-contact-history__from is-deleted">
                                                        <del>{Vtiger_Util_Helper::toVtiger6SafeHTML($PRE_DISPLAY_VALUE)}</del>
                                                    </div>
                                                {else if $MK_FIELD_HAS_NEW}
                                                    <div class="update-to mk-contact-history__to">
                                                        <em>{Vtiger_Util_Helper::toVtiger6SafeHTML($POST_DISPLAY_VALUE)}</em>
                                                    </div>
                                                {else}
                                                    <div class="update-from mk-contact-history__from">
                                                        <span class="mk-contact-history__note">{vtranslate('LBL_CHANGED')}</span>
                                                    </div>
                                                {/if}
                                            </div>
                                        {else}
                                            <div class="updateInfoContainer mk-contact-history__field is-changed">
                                                <div class="update-name mk-contact-history__field-name">
                                                    <span class="field-name">{vtranslate($FIELDMODEL->getName(),$MODULE_NAME)}</span>
                                                    <span class="mk-contact-history__note">{vtranslate('LBL_CHANGED')}</span>
                                                </div>
                                            </div>
                                        {/if}
                                    {/foreach}
                                </div>
                            </li>
                        {else if ($RECENT_ACTIVITY->isRelationLink() || $RECENT_ACTIVITY->isRelationUnLink())}
                            {assign var=RELATED_MODULE value= $RELATION->getLinkedRecord()->getModuleName()}
                            <li class="mk-contact-history__item mk-contact-history__item--relation">
                                <time class="update_time mk-contact-history__time cursorDefault">
                                    <small title="{Vtiger_Util_Helper::formatDateTimeIntoDayString($RELATION->get('changedon'))}">
                                        {Vtiger_Util_Helper::formatDateDiffInStrings($RELATION->get('changedon'))}
                                    </small>
                                </time>
                                <div class="update_icon mk-contact-history__avatar bg-info-{$RELATED_MODULE|strtolower}">
                                    {if {$RELATED_MODULE|strtolower eq 'modcomments'}}
                                        {assign var="VICON_MODULES" value="vicon-chat"}
                                        <i class="update_image {$VICON_MODULES}"></i>
                                    {else}
                                        <span class="update_image">{Vtiger_Module_Model::getModuleIconPath($RELATED_MODULE)}</span>
                                    {/if}
                                </div>
                                <div class="update_info mk-contact-history__main">
                                    <h5 class="mk-contact-history__title">
                                        <span class="field-name">
                                            {vtranslate($RELATION->getLinkedRecord()->getModuleName(), $RELATION->getLinkedRecord()->getModuleName())}
                                        </span>
                                        <span class="mk-contact-history__verb">
                                            {if $RECENT_ACTIVITY->isRelationLink()}
                                                {vtranslate('LBL_LINKED', $MODULE_NAME)}
                                            {else}
                                                {vtranslate('LBL_UNLINKED', $MODULE_NAME)}
                                            {/if}
                                        </span>
                                    </h5>
                                    <div class="updateInfoContainer mk-contact-history__field is-linked">
                                        {assign var=PERMITTED value=1}
                                        {if $RELATION->getLinkedRecord()->getModuleName() eq 'Calendar'}
                                            {if isPermitted('Calendar', 'DetailView', $RELATION->getLinkedRecord()->getId()) eq 'yes'}
                                                {assign var=PERMITTED value=1}
                                            {else}
                                                {assign var=PERMITTED value=0}
                                            {/if}
                                        {/if}
                                        {if $PERMITTED}
                                            {if $RELATED_MODULE eq 'ModComments'}
                                                <span class="mk-contact-history__linked-name">{$RELATION->getLinkedRecord()->getName()}</span>
                                            {else}
                                                {assign var=DETAILVIEW_URL value=$RELATION->getRecordDetailViewUrl()}
                                                {if $DETAILVIEW_URL}
                                                    <a class="mk-contact-history__linked-name" {if stripos($DETAILVIEW_URL, 'javascript:') === 0}onclick{else}href{/if}='{$DETAILVIEW_URL}'>{$RELATION->getLinkedRecord()->getName()}</a>
                                                {else}
                                                    <span class="mk-contact-history__linked-name">{$RELATION->getLinkedRecord()->getName()}</span>
                                                {/if}
                                            {/if}
                                        {/if}
                                    </div>
                                </div>
                            </li>
                        {else if $RECENT_ACTIVITY->isRestore()}
                        {/if}
                    {/if}
                {/foreach}
                {if $PAGING_MODEL->isNextPageExists()}
                    <li id="more_button" class="mk-contact-history__more">
                        <div class='update_icon' id="moreLink">
                            <button type="button" class="btn btn-success moreRecentUpdates">{vtranslate('LBL_MORE',$MODULE_NAME)}..</button>
                        </div>
                    </li>
                {/if}
            </ul>
        {else}
            <div class="summaryWidgetContainer mk-contact-history__empty">
                <p class="textAlignCenter">{vtranslate('LBL_NO_RECENT_UPDATES')}</p>
            </div>
        {/if}
    </div>
</div>
{/strip}
